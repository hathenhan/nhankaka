# Toshi – mascot thương hiệu Toshiko

Toshi là chú mèo may mắn màu tím với đôi tay vàng. Hình tượng lấy từ mèo vẫy tay maneki-neko của Nhật Bản
và từ chính biểu tượng Toshiko (ngôi sao – mái che – kim cương). Thư mục này chứa hình mascot, video
“Toshi xin chào”, bốn bảng giới thiệu và toàn bộ mã nguồn để dựng lại.

## Có gì trong thư mục

| Đường dẫn | Nội dung |
|---|---|
| `toshi-xin-chao.mp4` | Video dọc 1080 × 1920, 16 giây, 30 khung hình/giây (Reels, TikTok, Shorts) |
| `toshi-xin-chao-16x9.mp4` | Video ngang 1920 × 1080, cùng nội dung (YouTube, màn hình showroom) |
| `audio/toshi-xin-chao-nhac-nen.wav` | Nhạc nền và hiệu ứng của video, không có lời (để thu lại giọng người thật) |
| `sheets/*.png` | 4 bảng giới thiệu 2880 × 1620: ý nghĩa, biểu cảm, màu sắc và cách dùng, kịch bản video |
| `sheets/*.html` | Nguồn của 4 bảng trên |
| `svg/` | 10 tệp vector: 8 dáng toàn thân và 2 bản cận mặt |
| `png/` | 7 dáng nền trong suốt 2000 × 2200 và 2 ảnh đại diện 1024 × 1024 |
| `fonts/` | Montserrat và Be Vietnam Pro, dùng khi dựng video và bảng |
| `src/` | Mã nguồn: bộ vẽ mascot, cảnh video, âm thanh, công cụ xuất |

## Ý nghĩa thiết kế

| Chi tiết | Ý nghĩa |
|---|---|
| Ngôi sao 4 cánh | Ngôi sao của biểu tượng Toshiko, lấp lánh cả trong đôi mắt |
| Đôi tai và trán chữ V | Hình “mái che” với đường cắt chữ V của biểu tượng |
| Viên kim cương | Viên kim cương của biểu tượng, đeo trước ngực |
| Gương mặt trái tim | Chữ “Tâm” trong slogan “Tận tâm nâng tầm xuất sắc” |
| Đôi tay vàng | Đôi tay mát-xa khéo léo; đệm thịt hình ngôi sao |
| Dáng vẫy tay | Dáng mèo may mắn maneki-neko: lời chào và lời mời |

## Theo Toshiko Brand Kit

- **Màu:** `toshiko-purple #5B2982`, `purple-deep #3E1A5C`, `toshiko-gold #FBB61B`, `gold-light #FFCC60`,
  `gold-deep #EAA222`, `purple-tint #F1EAF7`, `ink #24132F`.
- **Ngoài bảng màu:** má hồng `#FF8DB5`, mũi `#FF6F9F` và vài sắc tím sáng hơn để tạo khối. Chỉ dùng trên mascot.
- **Chữ:** Montserrat 700–800 cho tiêu đề, Be Vietnam Pro cho nội dung.
- **Logo:** luôn dùng tệp gốc trong `src/assets/brand/` (lấy từ Brand Kit), không vẽ lại. Cảnh kết của video
  dùng bản vàng, chữ trắng trên nền tím; logo rộng 33,5% khung hình ở bản dọc và 30% ở bản ngang.
- **Nền:** đặt Toshi trên nền trắng hoặc tím nhạt. Trên nền tím cần một vầng sáng phía sau, vì thân tím sẽ
  chìm vào nền. Vàng chỉ là màu nhấn, không làm nền lớn.
- **Cỡ nhỏ:** dưới 96 px nên dùng bản cận mặt `svg/toshi-mat.svg` (đây là đề xuất, Brand Kit chưa quy định).

## Dựng lại

Cần Node.js có Playwright (Chromium), ffmpeg (có libx264, aac và bộ lọc rubberband) và Python 3 có numpy.

```bash
cd mascot/src
node export_static.js                       # svg/ và png/
python3 build_audio.py --out-dir build      # build/audio.wav và assets/timeline.js
node render_video.js --out ../toshi-xin-chao.mp4 --audio build/audio.wav
node render_video.js --layout wide --out ../toshi-xin-chao-16x9.mp4 --audio build/audio.wav
node render_sheets.js                       # sheets/*.png từ sheets/*.html
```

- Đổi dáng, biểu cảm hay màu của mascot: sửa `src/toshi.js` rồi chạy lại `export_static.js`.
- Đổi lời thoại hay thời lượng: sửa `VOICE` trong `src/build_audio.py` và các mốc `T` trong `src/scene.html`.
- Bản đọc thô nằm sẵn trong `src/assets/voice/`. Muốn máy đọc lại thì cần Piper TTS và giọng
  `vi_VN-vais1000-medium`; `src/tools/pick_voice_takes.py` chọn bản rõ lời nhất và
  `src/tools/check_audio.py` nghe lại bản trộn bằng nhận dạng giọng nói (sherpa-onnx).

## Lưu ý về giọng đọc

Giọng trong video là giọng máy (Piper TTS). Lời thoại đã được kiểm bằng nhận dạng giọng nói, nhưng chưa có
người nghe duyệt. Riêng chữ “tầm” trong slogan được hạ cao độ 2 nửa cung để không lẫn với “tâm”. Khi phát hành
chính thức nên thu giọng người thật trên nền `audio/toshi-xin-chao-nhac-nen.wav`.

## Ghi công và giấy phép

- Phông Montserrat và Be Vietnam Pro: SIL Open Font License 1.1 (xem `fonts/OFL-*.txt`).
- Giọng đọc: Piper TTS, giọng `vi_VN-vais1000-medium`, giấy phép CC BY 4.0. Khi đăng video cần ghi nguồn giọng đọc.
- Nhạc nền và hiệu ứng: tự soạn, tổng hợp bằng mã trong `src/build_audio.py`.
- Logo Toshiko: tệp gốc từ Toshiko Brand Kit, thuộc quyền của Toshiko.
