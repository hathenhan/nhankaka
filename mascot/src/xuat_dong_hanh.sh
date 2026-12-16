#!/usr/bin/env bash
# Xuất trọn bộ "Toshi đồng hành" từ scene_thuyen.html vào mascot/dong-hanh/:
#   toshi-dong-hanh.png / .jpg   ảnh tĩnh 1086 x 1448 (khung SCENE.still của cảnh: lúc Toshi vẫy chào, cảnh đúng như ảnh gốc)
#   toshi-dong-hanh.mp4          video H.264, 30 khung hình/giây, vòng lặp 6 giây phát hai lần (12 giây)
#   toshi-dong-hanh.gif          ảnh động lặp vô hạn, 15 khung hình/giây, rộng 540 px
# Cần: Node + Playwright (Chromium), ffmpeg, Python + Pillow; ảnh nền trong assets/thuyen/ (xem tools/prep_canh.py).
set -euo pipefail
cd "$(dirname "$0")"
OUT=../dong-hanh
K=build/thuyen/khung
mkdir -p "$OUT"

node render_canh.js --still auto --out "$OUT/toshi-dong-hanh.png"
python3 -c "import sys; from PIL import Image; Image.open(sys.argv[1]).convert('RGB').save(sys.argv[2], quality=95, subsampling=0, optimize=True)" \
  "$OUT/toshi-dong-hanh.png" "$OUT/toshi-dong-hanh.jpg"

rm -rf "$K"
node render_canh.js --frames "$K" --fps 30
N=$(ls "$K" | wc -l)

# Video: phát vòng lặp hai lần; RGB -> YUV theo BT.709 (gắn nhãn đầy đủ) để màu không lệch khi phát.
ffmpeg -y -loglevel error -framerate 30 -i "$K/k%04d.png" \
  -vf "loop=loop=1:size=$N:start=0,scale=out_color_matrix=bt709:out_range=tv,format=yuv420p" \
  -c:v libx264 -preset slow -crf 16 -profile:v high -pix_fmt yuv420p \
  -color_primaries bt709 -color_trc bt709 -colorspace bt709 -color_range tv \
  -g 60 -movflags +faststart -metadata title="Toshi đồng hành" "$OUT/toshi-dong-hanh.mp4"

# Ảnh động GIF: lấy mỗi khung thứ hai (15 khung hình/giây), bảng 256 màu dựng riêng cho cảnh này.
ffmpeg -y -loglevel error -framerate 30 -i "$K/k%04d.png" \
  -vf "fps=15,scale=540:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=256:stats_mode=full[p];[b][p]paletteuse=dither=bayer:bayer_scale=4:diff_mode=rectangle" \
  -loop 0 "$OUT/toshi-dong-hanh.gif"

ls -la "$OUT"
