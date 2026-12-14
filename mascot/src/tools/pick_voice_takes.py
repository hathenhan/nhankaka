#!/usr/bin/env python3
"""Công cụ phụ: đọc mỗi câu thoại nhiều lần bằng Piper TTS, dùng nhận dạng giọng nói (sherpa-onnx,
mô hình zipformer tiếng Việt) "nghe lại" từng bản và giữ bản rõ lời nhất vào assets/voice/<id>.wav.

Giọng máy mỗi lần đọc hơi khác nhau (nhất là thanh điệu: "nâng tầm" dễ thành "nâng tâm"), nên bước này
chọn bản phát âm chuẩn nhất một cách khách quan:
  1. Mỗi bản được nghe lại trong NĂM điều kiện: bản thô, bản đã nâng cao độ đúng như trong video
     (build_audio.process_voice), bản đó có thêm khoảng lặng ngắn / dài ở hai đầu, và bản đã qua bộ giới hạn
     mềm của khâu trộn. Rõ lời ở cả năm mới tính là "đạt" — loại được những bản máy chỉ nghe đúng may rủi.
  2. Với chữ dễ sai thanh điệu (TONE), đo thẳng cao độ (F0): chữ mang thanh huyền phải THẤP hơn chữ thanh
     ngang đứng trước; trong các bản đạt, ưu tiên bản có độ chênh rõ nhất.

Dùng: python3 tools/pick_voice_takes.py --voice-model <vi_VN-vais1000-medium.onnx> --asr-dir <thư mục mô hình ASR>
      [--takes 12] [--only slogan,ten]
"""
import argparse, difflib, glob, os, sys, tempfile, wave
import numpy as np

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
from build_audio import VOICE, SYNTH_SPEED, SR, process_voice  # noqa: E402

# Lời mong đợi khi máy nghe lại (tên riêng Toshi/Toshiko máy thường nghe thành "tô xi"/"toxico")
EXPECT = {
    'chao': 'xin chào cả nhà',
    'ten': 'mình là tô xi người bạn đồng hành của toxico',
    'tay': 'với cả trái tim mình tận tâm chăm sóc sức khỏe cho cả gia đình',
    'slogan': 'toxico tận tâm nâng tầm xuất sắc',
}
# Cụm từ bắt buộc phải nghe ra đúng trong cả năm điều kiện
MUST = {'ten': ['mình là', 'người bạn đồng hành'], 'slogan': ['tận tâm nâng tầm xuất sắc'], 'tay': ['cả trái tim', 'tận tâm chăm sóc sức khỏe cho cả gia đình'], 'chao': ['xin chào cả nhà']}
# Thanh điệu cần soi kỹ: (cụm từ làm mốc, vị trí chữ thanh ngang, vị trí chữ phải thấp hơn) tính theo từ trong cụm
TONE = {'slogan': ('tận tâm nâng tầm xuất', 1, 3)}


def f0_track(x, sr, hop=0.005, win=0.04, lo=110, hi=520):
    """Cao độ theo thời gian bằng tự tương quan (0 = không có giọng)."""
    n, h, out = int(win * sr), int(hop * sr), []
    for i in range(0, len(x) - n, h):
        f = x[i:i + n] * np.hanning(n)
        if np.sqrt((f ** 2).mean()) < 0.015:
            out.append(0.0); continue
        ac = np.correlate(f, f, 'full')[n - 1:]
        a, b = int(sr / hi), int(sr / lo)
        k = a + int(np.argmax(ac[a:b]))
        out.append(sr / k if ac[k] / (ac[0] + 1e-9) > 0.5 else 0.0)
    return np.array(out), hop


def tone_drop(y, words, vid):
    """Chữ thanh huyền thấp hơn chữ thanh ngang bao nhiêu cung (âm = thấp hơn = đúng). None nếu không đo được."""
    if vid not in TONE:
        return None
    phrase, i_ref, i_tgt = TONE[vid]
    names = [w for w, _ in words]
    ph = phrase.split()
    # chấp nhận máy nghe nhầm dấu của chính chữ đang soi (ví dụ "tâm" thay cho "tầm")
    strip = lambda w: w.replace('ầ', 'â')
    for i in range(len(names) - len(ph) + 1):
        if [strip(w) for w in names[i:i + len(ph)]] == [strip(w) for w in ph]:
            break
    else:
        return None
    f0, hop = f0_track(y, SR)
    def seg(j):
        a, b = int(words[i + j][1] / hop), int(words[i + j + 1][1] / hop)
        v = f0[a:b]
        return v[v > 0]
    ref, tgt = seg(i_ref), seg(i_tgt)
    if len(ref) < 8 or len(tgt) < 8:
        return None
    return float(12 * np.log2(np.median(tgt) / np.median(ref[int(len(ref) * 0.4):])))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--voice-model', required=True)
    ap.add_argument('--asr-dir', required=True)
    ap.add_argument('--takes', type=int, default=12)
    ap.add_argument('--only', default='', help='chỉ chọn lại các câu này, ví dụ: slogan,ten')
    ap.add_argument('--out-dir', default=os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'assets', 'voice'))
    a = ap.parse_args()
    import sherpa_onnx
    from piper_tts import PiperVoice, SynthesisConfig
    d = a.asr_dir
    rec = sherpa_onnx.OfflineRecognizer.from_transducer(
        encoder=glob.glob(d + '/encoder*.onnx')[0], decoder=glob.glob(d + '/decoder*.onnx')[0],
        joiner=glob.glob(d + '/joiner*.onnx')[0], tokens=d + '/tokens.txt', num_threads=4,
        sample_rate=16000, feature_dim=80, decoding_method='greedy_search')

    def hear(x, sr):
        """-> (lời nghe được, [(từ, giây bắt đầu), ...])"""
        s = rec.create_stream(); s.accept_waveform(sr, np.asarray(x, dtype=np.float32)); rec.decode_stream(s)
        words = []
        for tok, t in zip(s.result.tokens, s.result.timestamps):
            if tok.startswith(' ') or not words:
                words.append([tok.strip().lower(), t])
            else:
                words[-1][0] += tok.lower()
        return s.result.text.strip().lower(), words

    def score(heard, vid):
        return difflib.SequenceMatcher(None, heard, EXPECT[vid]).ratio()

    voice = PiperVoice.load(a.voice_model, a.voice_model + '.json')
    os.makedirs(a.out_dir, exist_ok=True)
    only = [s for s in a.only.split(',') if s]
    tmp = tempfile.mkdtemp(prefix='toshi_takes_')
    for v in VOICE:
        if only and v['id'] not in only:
            continue
        cands = []
        for k in range(a.takes):
            cfg = SynthesisConfig(length_scale=1.0 / v.get('speed', SYNTH_SPEED), noise_scale=0.667, noise_w_scale=0.8, normalize_audio=True)
            chunks = list(voice.synthesize(v['tts'], cfg))
            sr = chunks[0].sample_rate
            x = np.concatenate([c.audio_int16_array for c in chunks]).astype('<i2')
            raw = os.path.join(tmp, f"{v['id']}_{k}.wav")
            with wave.open(raw, 'wb') as w:
                w.setnchannels(1); w.setsampwidth(2); w.setframerate(sr); w.writeframes(x.tobytes())
            y = process_voice(raw, os.path.join(tmp, f"{v['id']}_{k}_proc.wav"))
            pad = lambda p, q: np.concatenate([np.zeros(int(p * SR)), y, np.zeros(int(q * SR))])
            h_proc, words = hear(y, SR)
            heard = [hear(x.astype(np.float32) / 32768, sr)[0], h_proc, hear(pad(0.15, 0.25), SR)[0], hear(pad(0.5, 0.5), SR)[0],
                     hear(np.tanh(y * 0.95 * 1.15) / np.tanh(1.15), SR)[0]]
            n_pass = sum(1 for h in heard if all(m in h for m in MUST[v['id']]))
            cands.append({'pass': n_pass, 'score': min(score(h, v['id']) for h in heard), 'dur': len(y) / SR,
                          'raw': heard[0], 'proc': heard[1], 'x': x, 'sr': sr, 'tone': tone_drop(y, words, v['id']), 'words': words})
        med = float(np.median([c['dur'] for c in cands]))
        # xếp hạng: đạt nhiều điều kiện nhất -> nghe ra đúng nguyên văn (kể cả tên riêng) ở mọi điều kiện
        #           -> thanh điệu rõ nhất (nếu có đo) -> độ dài trung bình
        cands.sort(key=lambda c: (-c['pass'], 0 if c['score'] >= 0.95 else 1, c['tone'] if c['tone'] is not None else 0.0, abs(c['dur'] - med)))
        best = cands[0]
        with wave.open(os.path.join(a.out_dir, v['id'] + '.wav'), 'wb') as w:
            w.setnchannels(1); w.setsampwidth(2); w.setframerate(best['sr']); w.writeframes(best['x'].tobytes())
        n_ok = sum(1 for c in cands if c['pass'] == 5)
        tone = lambda c: '' if c['tone'] is None else f", thanh điệu {c['tone']:+.1f} cung"
        print(f"{v['id']:7s} {n_ok}/{len(cands)} bản đạt cả 5 điều kiện. Chọn bản {best['dur']:.2f}s, đạt {best['pass']}/5{tone(best)}{'' if best['pass'] == 5 else '  (CHƯA ĐẠT - nên đọc lại)'}")
        print(f"          thô: \"{best['raw']}\"\n          đã xử lý: \"{best['proc']}\"")
        print('          mốc từng từ (giây, tính từ đầu câu): ' + '  '.join(f"{w}@{t:.2f}" for w, t in best['words']))
        for c in cands[1:]:
            print(f"          (loại) {c['dur']:.2f}s đạt {c['pass']}/5{tone(c)}: \"{c['raw']}\" | \"{c['proc']}\"")


if __name__ == '__main__':
    main()
