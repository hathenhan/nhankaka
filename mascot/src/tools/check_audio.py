#!/usr/bin/env python3
"""Công cụ phụ: "nghe lại" bản trộn cuối bằng nhận dạng giọng nói để chắc lời thoại vẫn rõ khi đã có nhạc nền.

Kiểm tra: từng đoạn giọng tách riêng, từng câu trong bản trộn (nhiều cửa sổ cắt khác nhau), toàn bộ 16 giây,
và bản đã nén AAC như trong file MP4. In thêm mức âm lượng theo từng giây (giọng nói so với nhạc nền).

Dùng: python3 tools/check_audio.py --asr-dir <thư mục mô hình ASR zipformer tiếng Việt> [--build-dir build]
Thoát với mã 1 nếu có câu nào không nghe ra đủ các cụm từ bắt buộc.
"""
import argparse, glob, json, os, re, subprocess, sys, wave
import numpy as np

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, HERE)
from pick_voice_takes import MUST  # noqa: E402  (cùng thư mục tools)


def read(path):
    with wave.open(path, 'rb') as w:
        sr, ch = w.getframerate(), w.getnchannels()
        x = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float32) / 32768
    return (x.reshape(-1, ch).mean(axis=1) if ch > 1 else x), sr


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--asr-dir', required=True)
    ap.add_argument('--build-dir', default=os.path.join(HERE, 'build'))
    a = ap.parse_args()
    import sherpa_onnx
    d, b = a.asr_dir, a.build_dir
    rec = sherpa_onnx.OfflineRecognizer.from_transducer(
        encoder=glob.glob(d + '/encoder*.onnx')[0], decoder=glob.glob(d + '/decoder*.onnx')[0],
        joiner=glob.glob(d + '/joiner*.onnx')[0], tokens=d + '/tokens.txt', num_threads=4,
        sample_rate=16000, feature_dim=80, decoding_method='greedy_search')

    def hear(x, sr):
        s = rec.create_stream(); s.accept_waveform(sr, np.asarray(x, dtype=np.float32)); rec.decode_stream(s)
        return s.result.text.strip().lower()

    tl = json.loads(re.search(r'=\s*(\{.*\});', open(os.path.join(HERE, 'assets', 'timeline.js'), encoding='utf-8').read(), re.S).group(1))
    mix, sr = read(os.path.join(b, 'audio.wav'))
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', os.path.join(b, 'audio.wav'), '-c:a', 'aac', '-b:a', '192k', os.path.join(b, '_aac.m4a')], check=True)
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', os.path.join(b, '_aac.m4a'), '-c:a', 'pcm_s16le', os.path.join(b, '_aac.wav')], check=True)
    aac, _ = read(os.path.join(b, '_aac.wav'))
    os.remove(os.path.join(b, '_aac.m4a')); os.remove(os.path.join(b, '_aac.wav'))

    bad = 0
    for v in tl['voice']:
        must = MUST[v['id']]
        ok = lambda t: all(m in t for m in must)
        clip, csr = read(os.path.join(b, f"voice_{v['id']}.wav"))
        tests = [('tách riêng', hear(clip, csr))]
        t0, t1 = v['start'], v['start'] + v['dur']
        for pre, post in [(0.15, 0.25), (0.05, 0.08), (0.3, 0.5), (0.8, 1.0)]:
            i, j = max(0, int((t0 - pre) * sr)), int((t1 + post) * sr)
            tests.append((f'trong bản trộn −{pre}/+{post}s', hear(mix[i:j], sr)))
            tests.append((f'qua AAC −{pre}/+{post}s', hear(aac[i:j], sr)))
        n_ok = sum(ok(t) for _, t in tests)
        bad += n_ok < len(tests)
        print(f"{v['id']:7s} đạt {n_ok}/{len(tests)}   \"{v['text']}\"")
        for name, t in tests:
            if not ok(t):
                print(f"          KHÔNG ĐẠT ({name}): \"{t}\"")
    full, full_aac = hear(mix, sr), hear(aac, sr)
    all_must = [m for v in tl['voice'] for m in MUST[v['id']]]
    for name, t in [('toàn bộ bản trộn', full), ('toàn bộ, qua AAC', full_aac)]:
        miss = [m for m in all_must if m not in t]
        bad += bool(miss)
        print(f"{name}: {'đủ lời' if not miss else 'THIẾU ' + str(miss)}\n   \"{t}\"")

    mono_music, _ = read(os.path.join(b, 'audio_music_only.wav'))
    db = lambda x: 20 * np.log10(np.sqrt(np.mean(x ** 2)) + 1e-9)
    print(f"đỉnh {np.abs(mix).max():.3f}, RMS {db(mix):.1f} dBFS, số mẫu chạm trần: {int((np.abs(mix) > 0.999).sum())}")
    print('giây:    ' + ' '.join(f'{s:5d}' for s in range(int(len(mix) / sr))))
    print('bản trộn ' + ' '.join(f'{db(mix[s * sr:(s + 1) * sr]):5.1f}' for s in range(int(len(mix) / sr))))
    print('nhạc nền ' + ' '.join(f'{db(mono_music[s * sr:(s + 1) * sr]):5.1f}' for s in range(int(len(mono_music) / sr))))
    sys.exit(1 if bad else 0)


if __name__ == '__main__':
    main()
