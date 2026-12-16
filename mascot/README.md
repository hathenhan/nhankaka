# Toshi – mascot thương hiệu Toshiko

Toshi là người bạn nhỏ của Toshiko: đội mũ tím, quàng khăn tung bay và mang trái tim vàng ôm cả gia đình.
Hình mascot là một ảnh 3D do thương hiệu cung cấp (`goc/mascot-goc.png`, một dáng duy nhất). Thư mục này chứa
bộ hình tĩnh, video “Toshi xin chào”, bốn bảng giới thiệu và toàn bộ mã nguồn để dựng lại.

Bản mascot đầu tiên (chú mèo vẽ vector) đã được thay bằng hình này; bản cũ còn trong lịch sử git, commit `b4a2fcd`.

## Có gì trong thư mục

| Đường dẫn | Nội dung |
|---|---|
| `toshi-xin-chao.mp4` | Video dọc 1080 × 1920, 16 giây, 30 khung hình/giây (Reels, TikTok, Shorts) |
| `toshi-xin-chao-16x9.mp4` | Video ngang 1920 × 1080, cùng nội dung (YouTube, màn hình showroom) |
| `audio/toshi-xin-chao-nhac-nen.wav` | Nhạc nền và hiệu ứng của video, không có lời (để thu lại giọng người thật) |
| `png/toshi*.png` | 6 biểu cảm nền trong suốt 1400 × 1400 và 2 ảnh đại diện 1024 × 1024 |
| `png/toshi-goc-tach-nen.png` | Hình gốc đã tách nền, đúng khổ ảnh gốc 1254 × 1254 |
| `goc/` | Ảnh gốc và mặt nạ tách nền |
| `sheets/*.png` | 4 bảng giới thiệu 2880 × 1620: giới thiệu, biểu cảm, màu sắc và cách dùng, kịch bản video |
| `sheets/*.html`, `sheets/frames/` | Nguồn của 4 bảng trên và 6 khung hình trích từ video |
| `fonts/` | Montserrat và Be Vietnam Pro, dùng khi dựng video và bảng |
| `src/` | Mã nguồn: tách lớp, bộ khung chuyển động, cảnh video, âm thanh, công cụ xuất |
| `dong-hanh/` | Cảnh “Toshi đồng hành” trên mũi thuyền: ảnh tĩnh, video, ảnh động. Chỉ có ở máy dựng, không đưa lên kho (xem mục dưới) |

## Sáu biểu cảm

| Tệp | Biểu cảm | Gợi ý dùng |
|---|---|---|
| `png/toshi.png` | Vẫy chào (dáng chuẩn, trùng với hình gốc) | Mở đầu video, banner, lời chào tại showroom |
| `png/toshi-cuoi-tit-mat.png` | Cười tít mắt | Cảm ơn khách hàng, chúc mừng, phản hồi tích cực |
| `png/toshi-nhay-mat.png` | Nháy mắt | Mẹo sức khỏe, ưu đãi, lời nhắn tinh nghịch |
| `png/toshi-mim-cuoi.png` | Mỉm cười | Tư vấn, hướng dẫn sử dụng, giải đáp thắc mắc |
| `png/toshi-thu-gian.png` | Thư giãn | Nghỉ ngơi, giấc ngủ, phút thư giãn trên ghế massage |
| `png/toshi-hao-hung.png` | Hào hứng | Khai trương, lễ Tết, những cột mốc đáng nhớ |

Ảnh đại diện: `png/toshi-avatar-tim.png` (nền tím, Toshi trong vầng sáng) và `png/toshi-avatar-tim-nhat.png` (nền tím nhạt).

## Ý nghĩa các chi tiết

Phần diễn giải dưới đây là đề xuất khi làm bảng giới thiệu, chưa phải nội dung thương hiệu đã duyệt.

| Chi tiết | Ý nghĩa |
|---|---|
| Mũ tím mang tên Toshiko | Tên thương hiệu nằm ở vị trí dễ thấy nhất |
| Trái tim vàng ôm gia đình | Chữ “Tâm” trong “Tận tâm nâng tầm xuất sắc” |
| Ba biểu tượng sản phẩm | Ghế massage, máy chạy bộ và xe đạp tập |
| Đôi tai nghe viền vàng | Luôn lắng nghe để chăm sóc đúng nhu cầu |
| Khăn choàng tung bay | Năng động, sẵn sàng đồng hành cùng cả nhà |
| Ngón cái giơ cao | Tự tin về chất lượng |
| Bàn tay vẫy chào | Lời chào quen thuộc: “Xin chào cả nhà!” |

## Toshi chuyển động như thế nào

Hình gốc chỉ có một dáng, nên mọi chuyển động và biểu cảm đều dựng từ chính hình đó bằng một bộ khung 2D.
Không vẽ lại nhân vật và không dùng mô hình sinh ảnh; mô hình máy học duy nhất là BiRefNet để tách nền.

1. `src/tools/build_layers.py` tách nền, khử viền màu nền ở mép, rồi chia hình thành các lớp và gói vào
   `src/assets/mascot/layers.js`:
   - `body`: thân, đầu, mũ, khăn và tay “thích”.
   - `arm`: tay vẫy. Phần ống tay vốn khuất dưới đuôi khăn và nẹp vai được vẽ thêm (màu nội suy từ ống tay,
     phủ lại vân nỉ), để khi tay giơ lên không hở nền.
   - `shade`: bóng mà đuôi khăn và nẹp vai đổ lên ống tay, tách thành lớp nhân màu dính với thân. Tay xoay tới
     đâu thì bóng vẫn nằm đúng chỗ.
   - `occ`: đuôi khăn và nẹp vai, vẽ đè lên tay.
   - `spark`: ba nét lấp lánh cạnh bàn tay, mỗi nét nằm trong một ô riêng của ảnh để từng nét bung ra mà không
     kéo theo mép của nét bên cạnh.
   - Miếng dán “mắt nhắm” và “mắt cười”: xoá mắt bằng nội suy màu da, trả lại vân nỉ rồi kẻ một nét mi cong.
     Đây là chi tiết vẽ thêm duy nhất trên gương mặt.
2. `src/mascot_rig.js` vẽ các lớp bằng WebGL trên lưới tam giác. Một tư thế là một bộ tham số: nghiêng đầu
   (`headTilt`), tay vẫy (`arm`, `hand`), độ mở miệng (`mouth`), mắt (`eyeL`, `eyeR`, kiểu `closed` hoặc `happy`),
   nhướn mày (`brow`), nhấc ngón cái (`thumb`), khăn bay (`cape`, `capeAmp`), tim đập (`heart`), ba biểu tượng
   nảy (`icons`), nhịp thở (`breath`), nét lấp lánh (`spark`), cùng dời, co giãn và ngả cả người.
   Ở tư thế nghỉ, hình vẽ ra trùng với hình gốc đã tách nền; `build_layers.py` tự kiểm tra điều này trên nền
   sáng và nền tím.
3. Miệng khớp tiếng được tính ngay trong shader theo âm lượng giọng nói từng khung hình (`src/assets/timeline.js`).

Khớp vai uốn mềm (`shoulderWeight` trong `src/mascot_rig.js`): phần ống tay nhìn thấy xoay theo tay, phần khuất
dưới đuôi khăn đứng yên cùng thân, ở giữa chuyển dần. Nhờ vậy mép của phần vẽ thêm không trượt ra khỏi đuôi khăn
khi tay giơ cao.

Khớp vai đã được soi ở độ phóng to 8 đến 10 lần, trên nền sáng và nền tím, với tay xoay từ −12° đến +12° và đầu
nghiêng ±4,6°. Video dùng tay trong khoảng −6° đến +11,5°; hình “hào hứng” dùng −9°. Ngoài khoảng đó cần soi lại
trước khi dùng.

## Màu sắc

Màu đo trên hình mascot so với màu gần nhất trong Toshiko Brand Kit:

| Vùng trên Toshi | Màu đo được | Màu Brand Kit gần nhất |
|---|---|---|
| Mũ, khăn, giày | `#713579` | `toshiko-purple #5B2982` |
| Vùng tối của tím | `#502057` | `purple-deep #3E1A5C` |
| Viền vàng, trái tim | `#D9AB60` | `toshiko-gold #FBB61B` |
| Tia lấp lánh | `#FDD05E` | `gold-light #FFCC60` |
| Thân, mặt, tay | `#EBDBE5` | `purple-tint #F1EAF7` |
| Má hồng | `#EB9CAA` | không có trong Brand Kit |

Tím trên hình ngả hồng hơn và vàng dịu hơn mã màu chuẩn, vì đây là hình 3D có chất liệu và ánh sáng. Hình được
giữ nguyên màu như bản được cung cấp. Chữ, nền và đồ họa đi kèm vẫn dùng đúng mã màu Brand Kit. Tỷ lệ màu đo
trên dáng chuẩn: trắng 52%, tím 39%, vàng 6%, hồng 3%.

## Cách dùng

- **Nền:** đặt Toshi trên nền trắng hoặc tím nhạt. Trên nền tím cần một vầng sáng phía sau, vì mũ và khăn tím sẽ
  chìm vào nền.
- **Logo:** Toshi đi kèm logo, không thay thế logo. Chữ TOSHIKO và biểu tượng chữ V trên mũ, tai nghe và bụng là
  chi tiết có sẵn của hình mascot; chúng không phải logo chính thức trong Brand Kit (ngôi sao – mái che – kim
  cương). Logo chính thức luôn lấy từ tệp gốc trong `src/assets/brand/`, không vẽ lại, và giữ khoảng trống quanh
  logo ít nhất bằng chiều cao viên kim cương.
- **Cảnh kết của video:** logo dọc bản vàng, chữ trắng trên nền `toshiko-purple`; logo rộng 33,5% khung hình ở
  bản dọc và 30% ở bản ngang.
- **Chữ:** Montserrat 700–800 cho tiêu đề, Be Vietnam Pro cho nội dung.
- **Không** lật ngang (chữ Toshiko sẽ bị ngược), không đổi màu, kéo giãn hay cắt rời từng bộ phận.
- **In ấn:** hình gốc cao 1231 px, nên ở 300 dpi chỉ in đẹp tới khoảng 10 cm. Cần in lớn hơn thì phải có hình gốc
  độ phân giải cao hơn.

Các quy tắc về nền, cỡ in và ảnh đại diện là đề xuất; Brand Kit chưa có quy định riêng cho mascot.

## Cảnh “Toshi đồng hành” (ảnh con thuyền)

Bối cảnh chính là ảnh nhân vật đứng dang tay trên mũi thuyền giữa sông núi đầy hoa. Toshi đứng bên phải nhân vật,
trên thảm cỏ, tay vẫy về phía trước: hai người cùng đưa con thuyền Toshiko tới chân trời mới.

- **Giữ nguyên ảnh gốc:** con thuyền và nhân vật đứng yên, giữ nguyên từng điểm ảnh; không chỉnh mặt hay dáng người.
- **Chuyển động** (vòng lặp 6 giây, nối liền): cảnh phía sau nghiêng nhẹ qua lại quanh tâm khung hình (tối đa ~0,3°)
  như thuyền lắc trên sóng; mặt nước gợn chạy về phía người xem; mây trôi chậm; nắng chiếu từ góc trên bên trái;
  cánh hoa đỏ, tím, vàng, hồng (theo màu cây hoa trên sườn núi) bay trong gió; Toshi vẫy tay, cười tít mắt,
  tim đập hai nhịp, giơ ngón cái, ba biểu tượng sản phẩm nảy lần lượt.
- **Thêm vào ảnh:** Toshi và bóng của Toshi trên thảm cỏ, nắng, cánh hoa. Cỡ và chỗ đứng của Toshi là đề xuất
  (cao cỡ 2/3 người lớn đứng cùng độ sâu), sửa ở `TOSHI` trong `src/scene_thuyen.html`.

| Tệp | Nội dung |
|---|---|
| `dong-hanh/toshi-dong-hanh.png`, `.jpg` | Ảnh tĩnh 1086 × 1448 (khung hình lúc Toshi vẫy chào; trời, núi đúng như ảnh gốc) |
| `dong-hanh/toshi-dong-hanh.mp4` | Video 1086 × 1448, 30 khung hình/giây, vòng lặp phát hai lần (12 giây), không có tiếng |
| `dong-hanh/toshi-dong-hanh.gif` | Ảnh động lặp vô hạn, rộng 540 px, 15 khung hình/giây |

Ảnh gốc có người thật nên ảnh gốc và mọi thứ dựng từ nó (`src/assets/thuyen/`, `dong-hanh/`) nằm trong `.gitignore`,
không đưa lên kho; trên kho chỉ có mã nguồn. Dựng lại (cần ảnh gốc đặt ở `src/assets/thuyen/anh.png`):

```bash
cd mascot/src
python3 tools/tach_nguoi.py assets/thuyen/anh.png assets/thuyen/mat-na-nguoi.png   # tách người (rembg, chạy tại chỗ)
python3 tools/prep_canh.py assets/thuyen/anh.png assets/thuyen/mat-na-nguoi.png assets/thuyen
bash xuat_dong_hanh.sh                                                             # ../dong-hanh: ảnh tĩnh, MP4, GIF
```

- Mở `src/scene_thuyen.html` trong trình duyệt để xem cảnh chạy trực tiếp; thêm `?tat=lac,nuoc,may,hoa,nang,toshi,bong`
  để tắt bớt lớp khi so sánh.
- Các số đo đường bờ, mép boong trong `tools/prep_canh.py` là của riêng tấm ảnh này; đổi ảnh thì phải đo lại.

## Lời thoại của video

| Giây | Lời |
|---|---|
| 2,00 | “Xin chào cả nhà!” |
| 3,75 | “Mình là Toshi, người bạn đồng hành của Toshiko.” |
| 7,00 | “Với cả trái tim, mình tận tâm chăm sóc sức khỏe cho cả gia đình.” |
| 11,30 | “Toshiko – tận tâm nâng tầm xuất sắc!” |

Tên gọi “Toshi” và lời thoại là đề xuất, có thể đổi trong `src/build_audio.py`.

## Dựng lại

Cần Node.js có Playwright (Chromium), ffmpeg (có libx264, aac và bộ lọc rubberband) và Python 3 có numpy,
pillow, scipy, opencv-python-headless, pymatting.

```bash
cd mascot/src
python3 tools/build_layers.py               # tách nền, chia lớp -> assets/mascot/layers.js, ../png/toshi-goc-tach-nen.png
node export_static.js                       # ../png: 6 biểu cảm và 2 ảnh đại diện
python3 build_audio.py --out-dir build      # build/audio.wav, build/audio_music_only.wav, assets/timeline.js
node render_video.js --out ../toshi-xin-chao.mp4 --audio build/audio.wav
node render_video.js --layout wide --out ../toshi-xin-chao-16x9.mp4 --audio build/audio.wav
node render_video.js --still 2.72 --out khung.png   # chụp một khung hình (sheets/frames là các khung này thu về 460 × 818)
node render_sheets.js                       # ../sheets/*.png từ ../sheets/*.html
```

- **Đổi hình gốc:** thay `goc/mascot-goc.png`, chạy `python3 tools/build_layers.py --remask` (cần `pip install rembg`,
  lần đầu tải khoảng 1 GB mô hình) rồi đo lại các mốc toạ độ viết hoa ở đầu `tools/build_layers.py` và trong
  `mascot_rig.js`. Mọi toạ độ đều là điểm ảnh của đúng ảnh gốc hiện tại.
- **Thêm biểu cảm:** thêm một tư thế vào `POSES` trong `src/export_static.js`. Mở `src/static.html` để xem thử.
- **Đổi lời thoại hay thời lượng:** sửa `VOICE` trong `src/build_audio.py` và các mốc `T` trong `src/scene.html`.
- Bản đọc thô nằm sẵn trong `src/assets/voice/`. Muốn máy đọc lại thì cần Piper TTS và giọng
  `vi_VN-vais1000-medium`; `src/tools/pick_voice_takes.py` chọn bản rõ lời nhất và
  `src/tools/check_audio.py` nghe lại bản trộn bằng nhận dạng giọng nói (sherpa-onnx).
- `audio/toshi-xin-chao-nhac-nen.wav` là bản chép của `build/audio_music_only.wav`.

Bốn bảng giới thiệu cũng có trên Claude dưới dạng canvas (riêng tư, chỉ chủ tài khoản mở được):
https://claude.ai/artifact/YBzY3gyX3sDiTBttY6aUPR

## Lưu ý về giọng đọc

Giọng trong video là giọng máy (Piper TTS). Lời thoại đã được kiểm bằng nhận dạng giọng nói, nhưng chưa có
người nghe duyệt. Riêng chữ “tầm” trong slogan được hạ cao độ 2 nửa cung để không lẫn với “tâm”. Khi phát hành
chính thức nên thu giọng người thật trên nền `audio/toshi-xin-chao-nhac-nen.wav`.

## Ghi công và giấy phép

- Hình mascot và logo Toshiko: do Toshiko cung cấp, thuộc quyền của Toshiko.
- Phông Montserrat và Be Vietnam Pro: SIL Open Font License 1.1 (xem `fonts/OFL-*.txt`).
- Giọng đọc: Piper TTS, giọng `vi_VN-vais1000-medium`, giấy phép CC BY 4.0. Khi đăng video cần ghi nguồn giọng đọc.
- Nhạc nền và hiệu ứng: tự soạn, tổng hợp bằng mã trong `src/build_audio.py`.
- Tách nền: mô hình BiRefNet-general qua thư viện rembg; khử viền bằng pymatting.
- Cảnh “Toshi đồng hành”: ảnh bối cảnh do chủ dự án cung cấp; tách người bằng BiRefNet-portrait (rembg), tách mép
  mềm bằng pymatting, tất cả chạy tại chỗ.
