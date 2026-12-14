#!/usr/bin/env python3
"""Dựng phần âm thanh cho video "Toshi xin chào".

  1. Giọng đọc tiếng Việt: Piper TTS (giọng vi_VN-vais1000-medium, chạy offline),
     đọc chậm rồi tăng tốc 1.16x để giọng cao, trong hơn — hợp với nhân vật nhỏ.
  2. Nhạc nền + hiệu ứng: tổng hợp hoàn toàn bằng numpy (ukulele kiểu Karplus-Strong,
     marimba, chuông, bass, bộ gõ nhẹ) — nhạc tự soạn, không dùng mẫu âm thanh có bản quyền.
  3. Trộn, hạ nhạc khi có giọng nói, xuất audio.wav + timeline.js (mốc thời gian và
     đường bao âm lượng giọng nói để nhép miệng).

Dùng:  python3 build_audio.py --out-dir build
       Bản đọc thô nằm sẵn trong assets/voice/*.wav. Muốn đọc lại: xoá file tương ứng rồi thêm
       --voice-model /duong/dan/vi_VN-vais1000-medium.onnx. Thêm --no-voice để chỉ lấy nhạc nền.
"""
import argparse
import json
import os
import subprocess
import sys
import wave

import numpy as np

SR = 48000
BPM = 120
BEAT = 60.0 / BPM            # 0.5 s
BAR = 4 * BEAT               # 2 s
DURATION = 16.0              # 8 ô nhịp
FPS = 30

# ---- Lời thoại: text = phụ đề hiển thị, tts = cách viết để máy đọc đúng âm "Toshi/Toshiko" ----
VOICE = [
    {"id": "chao", "start": 2.00, "text": "Xin chào cả nhà!", "tts": "Xin chào cả nhà!"},
    {"id": "ten", "start": 3.75, "text": "Mình là Toshi, người bạn đồng hành của Toshiko.",
     "tts": "Mình là Tô xi, người bạn đồng hành của Tô xi cô."},
    {"id": "tay", "start": 7.00, "text": "Với cả trái tim, mình tận tâm chăm sóc sức khỏe cho cả gia đình.",
     "tts": "Với cả trái tim, mình tận tâm chăm sóc sức khỏe cho cả gia đình."},
    # Câu slogan: đọc chậm hơn một chút và hạ nhạc sâu hơn để nghe rõ từng thanh điệu.
    # "lower": giọng máy đọc chữ "tầm" (thanh huyền) chưa đủ thấp, lẫn với "tâm" khi có nhạc nền, nên hạ riêng
    # âm tiết đó 2 nửa cung. Mốc giây gắn với bản thu assets/voice/slogan.wav — nếu chọn lại bản đọc thì đo lại
    # (tools/pick_voice_takes.py in mốc từng từ) hoặc bỏ "lower" rồi kiểm tra bằng tools/check_audio.py.
    {"id": "slogan", "start": 11.30, "text": "Toshiko – tận tâm nâng tầm xuất sắc!",
     "tts": "Tô si cô, tận tâm nâng tầm xuất sắc.", "speed": 0.62, "duck": 0.82,
     "lower": [{"from": 1.40, "to": 1.64, "semitones": -2.0}]},
]
SYNTH_SPEED = 0.72           # đọc chậm lại...
PITCH_UP = 1.16              # ...rồi phát nhanh hơn 1.16 lần (cao hơn ~2,6 nửa cung)
DUCK = 0.65                  # hạ nhạc nền khi Toshi nói (0 = giữ nguyên, 1 = tắt hẳn)

rng = np.random.default_rng(7)


# ---------------------------------------------------------------- tiện ích
def n2f(name):
    """'C4' -> Hz"""
    names = {'C': 0, 'D': 2, 'E': 4, 'F': 5, 'G': 7, 'A': 9, 'B': 11}
    pc = names[name[0]]
    rest = name[1:]
    if rest[0] == '#':
        pc += 1; rest = rest[1:]
    elif rest[0] == 'b':
        pc -= 1; rest = rest[1:]
    midi = 12 * (int(rest) + 1) + pc
    return 440.0 * 2 ** ((midi - 69) / 12)


def tt(n):
    return np.arange(n) / SR


def fade(x, a=0.002, r=0.01):
    na, nr = int(a * SR), int(r * SR)
    x = x.copy()
    if na > 0: x[:na] *= np.linspace(0, 1, na)
    if nr > 0: x[-nr:] *= np.linspace(1, 0, nr)
    return x


def band_noise(dur, lo, hi):
    n = int(dur * SR)
    X = np.fft.rfft(rng.standard_normal(n))
    f = np.fft.rfftfreq(n, 1 / SR)
    w = 1 / (1 + (lo / np.maximum(f, 1)) ** 6) * 1 / (1 + (f / hi) ** 6)
    x = np.fft.irfft(X * w, n)
    return x / (np.abs(x).max() + 1e-9)


class Mix:
    def __init__(self, dur):
        self.buf = np.zeros((int(dur * SR) + SR, 2), dtype=np.float64)

    def add(self, x, t, gain=1.0, pan=0.0):
        i = int(round(t * SR))
        if i < 0: x = x[-i:]; i = 0
        n = min(len(x), len(self.buf) - i)
        if n <= 0: return
        a = (pan + 1) * np.pi / 4
        self.buf[i:i + n, 0] += x[:n] * gain * np.cos(a)
        self.buf[i:i + n, 1] += x[:n] * gain * np.sin(a)


# ---------------------------------------------------------------- nhạc cụ
def pluck(freq, dur, bright=0.5, decay=0.996):
    """Dây gảy kiểu Karplus-Strong (ukulele / guitar nylon)."""
    N = max(2, int(round(SR / freq)))
    buf = rng.uniform(-1, 1, N)
    k = int(2 + (1 - bright) * 6)                  # làm dịu bớt tiếng gảy
    buf = np.convolve(np.concatenate([buf[-k:], buf, buf[:k]]), np.ones(k) / k, 'same')[k:-k]
    buf -= buf.mean()
    periods = int(dur * SR / N) + 1
    out = np.empty(periods * N)
    for p in range(periods):
        out[p * N:(p + 1) * N] = buf
        buf = decay * 0.5 * (buf + np.roll(buf, 1))
    out = out[:int(dur * SR)]
    return fade(out / (np.abs(out).max() + 1e-9), 0.001, 0.03)


def marimba(freq, dur=0.9, hard=0.5):
    t = tt(int(dur * SR))
    x = np.sin(2 * np.pi * freq * t) * np.exp(-5.5 * t)
    x += 0.30 * np.sin(2 * np.pi * freq * 3.93 * t) * np.exp(-16 * t)
    x += 0.10 * hard * np.sin(2 * np.pi * freq * 9.6 * t) * np.exp(-38 * t)
    return fade(x, 0.002, 0.02)


def bell(freq, dur=1.6):
    t = tt(int(dur * SR))
    x = np.zeros_like(t)
    for ratio, amp, dec in [(1, 1.0, 3.2), (2.76, 0.45, 4.8), (5.4, 0.22, 7.5), (8.93, 0.10, 11)]:
        if freq * ratio < SR * 0.45:
            x += amp * np.sin(2 * np.pi * freq * ratio * t) * np.exp(-dec * t)
    return fade(x, 0.001, 0.05)


def bass(freq, dur=0.9):
    t = tt(int(dur * SR))
    x = np.sin(2 * np.pi * freq * t) + 0.28 * np.sin(2 * np.pi * 2 * freq * t) + 0.08 * np.sin(2 * np.pi * 3 * freq * t)
    return fade(x * np.exp(-3.2 * t), 0.006, 0.05)


def kick():
    t = tt(int(0.22 * SR))
    f = 46 + 70 * np.exp(-38 * t)
    return fade(np.sin(2 * np.pi * np.cumsum(f) / SR) * np.exp(-17 * t), 0.001, 0.02)


def snap():
    x = band_noise(0.09, 1400, 5200)
    return fade(x * np.exp(-55 * tt(len(x))), 0.0005, 0.01)


def shaker(dur=0.06):
    x = band_noise(dur, 6000, 13000)
    env = np.minimum(tt(len(x)) / 0.012, 1) * np.exp(-42 * tt(len(x)))
    return x * env


def woodblock(freq):
    t = tt(int(0.16 * SR))
    x = np.sin(2 * np.pi * freq * t) * np.exp(-34 * t) + 0.4 * np.sin(2 * np.pi * freq * 2.71 * t) * np.exp(-60 * t)
    return fade(x, 0.0005, 0.01)


def pop():
    t = tt(int(0.16 * SR))
    f = 260 + 1100 * (1 - np.exp(-30 * t))
    x = np.sin(2 * np.pi * np.cumsum(f) / SR) * np.exp(-26 * t)
    click = band_noise(0.02, 2000, 9000) * np.exp(-200 * tt(int(0.02 * SR)))
    x[:len(click)] += 0.5 * click
    return fade(x, 0.0005, 0.02)


def heartbeat():
    """Nhịp tim "thình-thịch": hai tiếng trầm, mềm (có thêm hoạ âm để loa điện thoại vẫn nghe được)."""
    def thump(f0, dur=0.17):
        t = tt(int(dur * SR))
        ph = 2 * np.pi * np.cumsum(f0 + 46 * np.exp(-42 * t)) / SR
        return fade((np.sin(ph) + 0.4 * np.sin(2 * ph) + 0.12 * np.sin(3 * ph)) * np.exp(-21 * t), 0.002, 0.03)
    out = np.zeros(int(0.42 * SR))
    a, b = thump(78), thump(92)
    out[:len(a)] += a
    i = int(0.15 * SR)
    out[i:i + len(b)] += 0.62 * b
    return out / (np.abs(out).max() + 1e-9)


def whoosh(dur=0.42, up=True):
    n = int(dur * SR)
    x = rng.standard_normal(n)
    y = np.zeros(n); lp = 0.0; bp = 0.0
    for i in range(n):                              # bộ lọc dải thông có tần số trượt
        p = i / n
        fc = 500 + 5500 * (p if up else 1 - p) ** 1.6
        g = 2 * np.sin(np.pi * fc / SR)
        hp = x[i] - lp - 0.7 * bp
        bp += g * hp; lp += g * bp
        y[i] = bp
    env = np.sin(np.pi * np.linspace(0, 1, n)) ** 1.5
    y *= env
    return y / (np.abs(y).max() + 1e-9)


def sparkle(dur=0.7, n=9, lo=84, hi=103):
    """Chùm chuông nhỏ lấp lánh (nốt ngẫu nhiên trong âm giai ngũ cung Đô trưởng)."""
    out = np.zeros(int((dur + 0.9) * SR))
    penta = [0, 2, 4, 7, 9]
    for i in range(n):
        m = rng.integers(lo, hi)
        m = 12 * (m // 12) + penta[rng.integers(0, 5)]
        b = bell(440 * 2 ** ((m - 69) / 12), 0.7) * rng.uniform(0.4, 1.0)
        s = int(rng.uniform(0, dur) * SR)
        out[s:s + len(b)] += b[:len(out) - s]
    return out / (np.abs(out).max() + 1e-9)


# ---------------------------------------------------------------- bản nhạc
UKE = {  # thế bấm ukulele (dây G C E A)
    'C': ['G4', 'C4', 'E4', 'C5'],
    'Am': ['A4', 'C4', 'E4', 'A4'],
    'F': ['A4', 'C4', 'F4', 'A4'],
    'G': ['G4', 'D4', 'G4', 'B4'],
}
BASS = {'C': ('C3', 'G2'), 'Am': ('A2', 'E3'), 'F': ('F2', 'C3'), 'G': ('G2', 'D3')}


def strum(m, chord, t, down=True, vel=1.0):
    notes = UKE[chord] if down else UKE[chord][::-1]
    for i, nm in enumerate(notes):
        m.add(pluck(n2f(nm), 1.1, bright=0.55, decay=0.9955), t + i * 0.013, 0.16 * vel, pan=-0.25 + 0.12 * i)


def compose():
    music = Mix(DURATION)      # nhạc nền (sẽ hạ âm lượng khi có giọng)
    sfx = Mix(DURATION)        # hiệu ứng (không hạ)

    # --- ô 0 (0–2 s): ngôi sao rơi xuống, Toshi bật ra
    for nm, t in [('C7', 0.06), ('G6', 0.22), ('E6', 0.38), ('C6', 0.54), ('G5', 0.70)]:
        sfx.add(bell(n2f(nm), 1.0), t, 0.30, pan=0.2)
    sfx.add(sparkle(0.7, 8), 0.05, 0.16)
    sfx.add(whoosh(0.34, up=True), 0.68, 0.22)
    sfx.add(pop(), 1.0, 0.62)
    for nm in ['C5', 'E5', 'G5', 'C6']:
        music.add(marimba(n2f(nm), 1.0), 1.0, 0.3)
    music.add(bass(n2f('C3'), 0.9), 1.0, 0.42)
    music.add(marimba(n2f('G4'), 0.5), 1.5, 0.2); music.add(marimba(n2f('B4'), 0.5), 1.75, 0.22)

    # --- ô 1–6 (2–14 s): nhịp chính
    bars = [['C'], ['Am'], ['F'], ['G'], ['C'], ['F', 'G']]
    melody = [
        [('E5', 0), ('G5', 1), ('A5', 2), ('G5', 3)],
        [('E5', 0), ('D5', 1), ('C5', 2)],
        [('F5', 0), ('A5', 1), ('C6', 2), ('A5', 3)],
        [('G5', 0), ('B5', 1), ('D6', 2)],
        [('E5', 0), ('G5', 1), ('C6', 2), ('G5', 3)],
        [('A5', 0), ('G5', 1)],
    ]
    for b, chords in enumerate(bars):
        t0 = (b + 1) * BAR
        chord_at = lambda slot: chords[min(len(chords) - 1, slot * len(chords) // 8)]
        # ukulele: X . X x . x X x   (xuống – xuống lên – lên xuống lên)
        for slot, down, vel in [(0, True, 1.0), (2, True, 0.8), (3, False, 0.55), (5, False, 0.6), (6, True, 0.8), (7, False, 0.55)]:
            strum(music, chord_at(slot), t0 + slot * BEAT / 2, down, vel)
        # bass: nốt gốc ở phách 1, nốt quãng năm ở phách 3
        if len(chords) == 1:
            r, f = BASS[chords[0]]
            music.add(bass(n2f(r)), t0, 0.40); music.add(bass(n2f(f)), t0 + 2 * BEAT, 0.32)
        else:
            music.add(bass(n2f(BASS[chords[0]][0])), t0, 0.40); music.add(bass(n2f(BASS[chords[1]][0])), t0 + 2 * BEAT, 0.38)
        # bộ gõ nhẹ
        for beat in range(4):
            t = t0 + beat * BEAT
            if beat in (0, 2): music.add(kick(), t, 0.34)
            else: music.add(snap(), t, 0.13, pan=0.15)
            music.add(shaker(), t, 0.05, pan=-0.3); music.add(shaker(), t + BEAT / 2, 0.075, pan=-0.3)
        for nm, beat in melody[b]:
            music.add(marimba(n2f(nm), 0.8), t0 + beat * BEAT, 0.20, pan=0.2)

    # chuông nhỏ theo nhịp vẫy tay (2.0, 2.5, 3.0 s)
    for i, t in enumerate([2.0, 2.5, 3.0]):
        sfx.add(bell(n2f(['G6', 'A6', 'C7'][i]), 0.6), t, 0.07, pan=0.45)
    # "ting" khi Toshi nháy mắt, giơ ngón cái ở chữ "đồng hành"
    sfx.add(bell(n2f('E7'), 0.5), 5.25, 0.06, pan=0.3)
    # trái tim trên ngực đập ở chữ "trái tim" (7.5 và 8.0 s): nhịp tim "thình-thịch" + tiếng chuông ấm
    for t, g in [(7.5, 0.30), (8.0, 0.26)]:
        sfx.add(heartbeat(), t, g)
    sfx.add(bell(n2f('C7'), 0.7), 7.50, 0.06); sfx.add(sparkle(0.5, 6), 7.50, 0.06)
    # ba biểu tượng sản phẩm nảy lần lượt (8.5, 9.0, 9.5 s): ba nốt gõ đi lên, từ trái sang phải; 10.0 s cả ba cùng nảy
    for (nm, t), pan in zip([('G5', 8.5), ('A5', 9.0), ('C6', 9.5)], [-0.4, 0.0, 0.4]):
        sfx.add(woodblock(n2f(nm)), t, 0.14, pan=pan)
    sfx.add(woodblock(n2f('E6')), 10.0, 0.14); sfx.add(bell(n2f('E6'), 0.6), 10.0, 0.06)
    # "plip" khi chữ hiện ra
    for t in [2.03, 3.78, 7.15, 8.27]:
        sfx.add(woodblock(n2f('E6')), t, 0.07)
    # chuyển sang cảnh logo
    sfx.add(whoosh(0.36, up=True), 10.72, 0.12)
    sfx.add(pop(), 11.05, 0.26)
    sfx.add(sparkle(0.5, 6), 11.05, 0.07)

    # --- nhạc hiệu "To-shi-ko" (Mi – Son – Đô) rồi hợp âm kết
    for nm, t in [('E5', 13.5), ('G5', 13.75), ('C6', 14.0)]:
        sfx.add(bell(n2f(nm), 2.0), t, 0.32)
        sfx.add(marimba(n2f(nm), 1.0), t, 0.24)
    for i, nm in enumerate(['C4', 'G4', 'C5', 'E5', 'G5']):
        music.add(marimba(n2f(nm), 1.6), 14.0 + i * 0.012, 0.20)
    for i, nm in enumerate(UKE['C']):
        music.add(pluck(n2f(nm), 2.0, bright=0.6, decay=0.9975), 14.0 + i * 0.02, 0.20)
    music.add(bass(n2f('C3'), 1.6), 14.0, 0.44)
    music.add(kick(), 14.0, 0.34)
    sfx.add(sparkle(0.9, 12), 14.02, 0.11)
    return music, sfx


# ---------------------------------------------------------------- giọng nói
def tts_raw(model, v, path):
    """Đọc một câu bằng Piper và lưu bản thô (mono, 22,05 kHz)."""
    from piper_tts import PiperVoice, SynthesisConfig
    voice = PiperVoice.load(model, model + '.json')
    cfg = SynthesisConfig(length_scale=1.0 / v.get('speed', SYNTH_SPEED), noise_scale=0.667, noise_w_scale=0.8, normalize_audio=True)
    chunks = list(voice.synthesize(v['tts'], cfg))
    x = np.concatenate([c.audio_int16_array for c in chunks]).astype('<i2')
    with wave.open(path, 'wb') as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(chunks[0].sample_rate); w.writeframes(x.tobytes())


def lower_syllable(y, t0, t1, semitones, tmp):
    """Hạ cao độ riêng một âm tiết trong khoảng [t0, t1] giây (ví dụ chữ mang thanh huyền mà giọng máy đọc
    chưa đủ thấp), giữ nguyên chất giọng (formant). Hai mối nối được dời về điểm lặng nhất quanh t0 / t1
    (chỗ ngậm hơi của phụ âm) và hoà chéo 12 ms nên không nghe thấy mối nối."""
    with wave.open(tmp, 'wb') as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(SR); w.writeframes((np.clip(y, -1, 1) * 32767).astype('<i2').tobytes())
    low = tmp[:-4] + '_low.wav'
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', tmp, '-af', f"rubberband=pitch={2 ** (semitones / 12):.5f}:formant=preserved:pitchq=quality",
                    '-ac', '1', '-ar', str(SR), '-c:a', 'pcm_s16le', low], check=True)
    with wave.open(low, 'rb') as w:
        z = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float64) / 32768
    os.remove(low)
    n = min(len(y), len(z))
    # căn thời gian hai bản theo đường bao âm lượng (bộ đổi cao độ có độ trễ vài mili giây)
    env = lambda v: np.convolve(np.abs(v[:n]), np.ones(480) / 480, 'same')[::48]
    ey, ez = env(y), env(z)
    lag = 48 * max(range(-60, 61), key=lambda k: float(np.dot(ey[60:-60], ez[60 + k:len(ez) - 60 + k])))
    z = np.roll(z, -lag)[:n]
    # dời mối nối về chỗ lặng nhất trong ±40 ms
    hop = int(0.005 * SR)
    e = np.array([np.sqrt(np.mean(y[i:i + hop] ** 2)) for i in range(0, n - hop, hop)])
    def quiet(t):
        i0, i1 = max(0, int((t - 0.04) * SR / hop)), min(len(e), int((t + 0.04) * SR / hop) + 1)
        return (i0 + int(np.argmin(e[i0:i1]))) * hop
    a, b, f = quiet(t0), quiet(t1), int(0.012 * SR)
    wgt = np.zeros(n); wgt[a:b] = 1
    ramp = 0.5 - 0.5 * np.cos(np.linspace(0, np.pi, 2 * f))
    wgt[a - f:a + f] = ramp; wgt[b - f:b + f] = ramp[::-1]
    out = y.copy(); out[:n] = y[:n] * (1 - wgt) + z * wgt
    return out


def process_voice(raw, proc, lower=None):
    """Bản đọc thô -> bản dùng trong video: nâng cao độ, lọc ù, nén nhẹ, cắt khoảng lặng.
    lower: danh sách âm tiết cần hạ cao độ riêng (xem lower_syllable). Ghi kết quả ra file proc."""
    with wave.open(raw, 'rb') as w:
        sr = w.getframerate()
    # tăng cao độ bằng cách phát nhanh hơn (giữ chất giọng tự nhiên), lọc ù, nén nhẹ
    af = (f"asetrate={sr}*{PITCH_UP},aresample={SR}:resampler=soxr,highpass=f=120,"
          "acompressor=threshold=-20dB:ratio=3:attack=4:release=90:makeup=3,alimiter=limit=0.9")
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', raw, '-af', af, '-ac', '1', '-ar', str(SR), '-c:a', 'pcm_s16le', proc], check=True)
    with wave.open(proc, 'rb') as w:
        y = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float64) / 32768
    # cắt khoảng lặng đầu/cuối (ngưỡng thấp để không cụt phụ âm mũi "m", "n")
    idx = np.nonzero(np.abs(y) > 0.006)[0]
    y = y[max(0, idx[0] - int(0.025 * SR)):min(len(y), idx[-1] + int(0.06 * SR))]
    y = fade(y / (np.abs(y).max() + 1e-9) * 0.9, 0.004, 0.03)
    for seg in lower or []:
        y = lower_syllable(y, seg['from'], seg['to'], seg['semitones'], proc)
    with wave.open(proc, 'wb') as w:      # file proc = đúng đoạn giọng sẽ đưa vào bản trộn
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(SR); w.writeframes((np.clip(y, -1, 1) * 32767).astype('<i2').tobytes())
    return y


def load_voice(voice_dir, model, out_dir):
    """Lấy bản đọc thô có sẵn trong assets/voice (đã chọn bằng tools/pick_voice_takes.py);
    câu nào chưa có thì đọc mới bằng Piper nếu có --voice-model."""
    clips = []
    for v in VOICE:
        raw = os.path.join(voice_dir, v['id'] + '.wav')
        if not os.path.exists(raw):
            if not model:
                continue
            tts_raw(model, v, raw)
        clips.append((v, process_voice(raw, os.path.join(out_dir, f"voice_{v['id']}.wav"), v.get('lower'))))
    return clips


def write_wav(path, stereo):
    with wave.open(path, 'wb') as w:
        w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR)
        w.writeframes((np.clip(stereo, -1, 1) * 32767).astype('<i2').tobytes())


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--voice-model', help='file .onnx của giọng Piper tiếng Việt (chỉ cần khi assets/voice thiếu câu)')
    ap.add_argument('--voice-dir', default=None, help='thư mục chứa bản đọc thô (mặc định: assets/voice)')
    ap.add_argument('--no-voice', action='store_true', help='chỉ làm nhạc nền, không lời')
    ap.add_argument('--out-dir', default='build')
    ap.add_argument('--duck', type=float, default=DUCK, help='mức hạ nhạc khi có giọng nói (0 = không hạ, 1 = tắt hẳn)')
    ap.add_argument('--timeline-js', default=None, help='nơi ghi timeline.js (mặc định: assets/timeline.js cạnh file này)')
    a = ap.parse_args()
    os.makedirs(a.out_dir, exist_ok=True)
    N = int(DURATION * SR)

    music, sfx = compose()
    mus = music.buf[:N]; fx = sfx.buf[:N]

    vbus = np.zeros(N)
    depth = np.zeros(N)
    info = []
    here = os.path.dirname(os.path.abspath(__file__))
    voice_dir = a.voice_dir or os.path.join(here, 'assets', 'voice')
    if not a.no_voice:
        os.makedirs(voice_dir, exist_ok=True)
        for v, y in load_voice(voice_dir, a.voice_model, a.out_dir):
            i = int(v['start'] * SR); n = min(len(y), N - i)
            vbus[i:i + n] += y[:n]
            j0, j1 = max(0, i - int(0.25 * SR)), min(N, i + n + int(0.25 * SR))
            depth[j0:j1] = np.maximum(depth[j0:j1], v.get('duck', a.duck))
            info.append({"id": v['id'], "text": v['text'], "start": v['start'], "dur": round(len(y) / SR, 3)})
            print(f"  giọng {v['id']:7s} bắt đầu {v['start']:5.2f}s dài {len(y) / SR:4.2f}s")

    # hạ nhạc trong lúc Toshi nói: xuống dần 0,2 s trước câu thoại, lên lại sau khi dứt lời
    k = np.hanning(int(0.4 * SR)); k /= k.sum()
    duck = 1 - np.convolve(depth, k, 'same')
    mus = mus * duck[:, None]

    mus_peak = np.abs(music.buf).max()
    mix = 0.95 * mus / mus_peak + 0.9 * fx + 0.95 * np.stack([vbus, vbus], axis=1)
    mix = np.tanh(mix * 1.15) / np.tanh(1.15)        # giới hạn mềm
    mix /= max(1.0, np.abs(mix).max() / 0.94)
    fi, fo = int(0.02 * SR), int(0.7 * SR)
    mix[:fi] *= np.linspace(0, 1, fi)[:, None]; mix[-fo:] *= np.linspace(1, 0, fo)[:, None] ** 1.5
    out_wav = os.path.join(a.out_dir, 'audio.wav')
    write_wav(out_wav, mix)
    write_wav(os.path.join(a.out_dir, 'audio_music_only.wav'), np.tanh((0.95 * music.buf[:N] / mus_peak + 0.9 * fx) * 1.1) * np.concatenate([np.ones(N - fo), np.linspace(1, 0, fo) ** 1.5])[:, None])

    # đường bao âm lượng giọng theo từng khung hình -> độ mở miệng 0..1
    frames = int(round(DURATION * FPS))
    hop = SR // FPS
    rms = np.array([np.sqrt(np.mean(vbus[f * hop:(f + 1) * hop] ** 2)) for f in range(frames)])
    if rms.max() > 0:
        ref = np.percentile(rms[rms > 0.01], 90)
        lip = np.clip(rms / ref, 0, 1) ** 0.75
        lip[rms < 0.012] = 0
        lip = np.round(np.convolve(lip, [0.2, 0.6, 0.2], 'same'), 3)
    else:
        lip = np.zeros(frames)

    tl = {"fps": FPS, "duration": DURATION, "bpm": BPM, "voice": info, "lip": lip.tolist()}
    tl_path = a.timeline_js or os.path.join(os.path.dirname(os.path.abspath(__file__)), 'assets', 'timeline.js')
    with open(tl_path, 'w', encoding='utf-8') as f:
        f.write('// Sinh tự động bởi build_audio.py — mốc lời thoại và độ mở miệng theo khung hình\n')
        f.write('window.TOSHI_TIMELINE = ' + json.dumps(tl, ensure_ascii=False) + ';\n')
    print(f'ghi {out_wav}  ({DURATION:.0f}s)  đỉnh {np.abs(mix).max():.2f}  rms {np.sqrt((mix ** 2).mean()):.3f}')
    print('ghi', tl_path)


if __name__ == '__main__':
    main()
