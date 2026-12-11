# Danh sách cần chủ shop xác nhận sau khi viết lại nội dung

Khi viết lại nội dung từ toshiko.vn, nhiều chỗ dữ liệu cũ tự mâu thuẫn. Bản mới chọn theo bảng thông số hoặc thông tin bảo hành; các mục dưới đây cần người nắm sản phẩm xác nhận. Sửa trong Admin hoặc trong `database/seeders/data/rewrite/`, sau đó chạy `php artisan content:check-duplicates`.

## Sản phẩm – lô 6
- Iron Running khung: mô tả cũ 62,6kg vs bảng thông số 62,5kg -> dùng 62,5kg.
- Z11 Plus chất liệu khung: thông số "nhựa cao cấp" vs mô tả "khung thép sơn tĩnh điện" -> viết là thép, bỏ chất liệu khỏi văn bản (cần xác nhận).
- T20 Pro ray: highlight "Khung SL" vs thông số "LS-track".
- TB01: bỏ tuyên bố "gấp đôi/gấp 3 hiệu quả"; các tuyên bố sức khoẻ viết thận trọng.
- Link tới bài viết cũ không có trên site mới đã bỏ.
## Sản phẩm – lô 7
- T21 New: meta cũ ghi bảo hành 2 năm, còn lại ghi 10 năm -> dùng 10 năm. Highlight "Khung L" vs thông số S-track (đã sửa điểm nổi bật thành "Khung S").
- Sakura: highlight "Con lăn 4D" vs thông số 6D (đã sửa điểm nổi bật thành 6D). Thông số viết "Sakaura".
- Run Lite: highlight băng tải 1200x420 vs thông số 410x1200 (đã sửa điểm nổi bật thành 410 x 1200).
- S1: meta cũ ghi gỗ Hemlock, còn lại Gaboon -> Gaboon.
- S2: con số "đốt 600 calo/30 phút" lấy từ trang S1, ghi "theo nhà sản xuất" (cần xác nhận cho S2).
- V3: nhiệt hồng ngoại + mô phỏng bàn tay chỉ có ở mô tả ngắn cũ.
## Sản phẩm – lô 1
- T98: mô tả ngắn cũ ghi 6D, còn lại 4D -> 4D.
- MC33: giảm xóc cao su (mô tả) vs lò xo (thông số) -> không nêu chất liệu; "60bB" -> "dưới 60dB".
- Z11: mô tả ngắn cũ "khung nhựa" vs thép -> thép; 210–310 calo/30 phút "theo nhà sản xuất".
- L3 (lược điện): tác dụng mọc tóc viết thận trọng "theo nhà sản xuất".
## Sản phẩm – lô 2
- MC22 Pro: FAQ cũ "bảo hành 3 năm" vs warranty_text (khung 10 năm, máy 6 năm, ván thảm 1 năm) -> theo warranty_text. Giảm chấn lò xo vs cao su -> không nêu.
- 9in1 Super Runner: diện tích chạy 460x1250 (mô tả) vs 490x1250 (thông số) -> 490. Bảo hành thông số "20 năm động cơ+khung / 6 năm bo" vs warranty_text -> theo warranty_text. "9 chức năng" nhưng nội dung cũ chỉ nêu 4.
- T92: màu nâu-vàng vs đen-nâu -> "tông nâu". Zero Gravity 180° chỉ có ở 1 tiêu đề cũ.
- T82: túi khí đùi vs mông -> "đùi và mông". Mô tả ngắn cũ nhắc nhầm T86 Pro.
## Sản phẩm – lô 3
- T81: cũ ghi "dưới 10 triệu" nhưng giá 10.900.000 -> "phân khúc giá rẻ".
- "63 tỉnh thành" -> "cả nước" (sau sáp nhập tỉnh).
- T79 Pro Sonic Wave: mô tả "tần số thấp" vs FAQ "tần số cao" — vẫn mâu thuẫn, cần xác nhận.
- M3: bảng thông số trong mô tả thay bằng 1 câu (450g, 5W, 5V, Type C); kích thước chỉ còn ở bảng thông số.
## Sản phẩm – lô 4
- MC22: FAQ cũ 3 năm vs 60 tháng (bo mạch, băng tải 12 tháng) -> 60 tháng. Giảm chấn: theo mô tả "cao su" (thông số ghi lò xo).
- Gen Z: FAQ cũ ghi tốc độ "100kg" (lỗi) -> 12 km/h.
- T70: màu "đỏ đô - vàng đồng" (mô tả) vs "đỏ đô kết hợp be" (FAQ) — vẫn khác nhau, cần xác nhận.
- Ultra Storm: độ dốc "18 cấp" (mô tả) vs "Tự động 18%" (thông số) -> 18 cấp.
- V9: bỏ tuyên bố đốt mỡ, hỗ trợ tiêu hoá. Chứng nhận QUACERT chỉ còn trong thông số.
## Sản phẩm – lô 0
- T80 Pro: túi khí mô tả (thái dương->chân) vs thông số (thái dương, vai, tay, bắp chân).
- X9: kích thước mô tả 110x108x48 cm vs thông số 870x530x1030 mm -> theo thông số.
- P9: FAQ cũ có tổng đài 1900 1891, agent đã thay bằng 0981 580 000 -> đã giữ lại 1900 1891; xác nhận số này còn dùng.
- MC33 Pro: giữ 3 con số thống kê có nguồn (40% tiết kiệm không gian, 80% giảm tai nạn - CPSC, 15% âm nhạc "có thể").
- T80 Pro: tên "Ghế massage 3D Toshiko T80" nhưng slug t80-pro.
## Sản phẩm – lô 5
- BPM-01: khối lượng 225g (mô tả) vs 252g (thông số) -> không nêu trong văn bản. Sai số ±3 mmHg (áp suất), ±5% (nhịp tim).
- T21 Pro: cũ ghi "dưới 10 triệu" nhưng giá 11.990.000 -> "giá mềm".
- V8: màu đèn xanh: "CLEAN" vs "chống nhăn" — mâu thuẫn giữ nguyên; "3 bánh răng" không giải thích.
- T59, T21 Pro: tuyên bố y tế giữ với "theo nhà sản xuất".
## Trang chính sách và hướng dẫn
- Đổi trả: 15 ngày (1 đổi 1) vs "thông báo trong 7 ngày"; thời gian hoàn tiền cho VNPay/MoMo/ZaloPay/PayOS/VietQR chưa có; mốc tính thời hạn hoàn tiền mơ hồ.
- Bảo hành: khung giá chồng lấn (10-20 / 20-40 / trên 40 triệu); "bảng 1" chỉ có ghế massage; máy chạy bộ 20 năm chỉ cho khung từ 10 triệu; đổi/nâng cấp ghế 15 ngày chưa có điều kiện; hỗ trợ ngoài bảo hành chưa rõ.
- Hotline khác nhau giữa các trang (0981 580 000, 08.1888.8866, 0916 150 000); fanpage Toshikovietnam vs vn.toshiko.
- Bảo mật: tên công ty "Công ty Cổ Phần Toshiko Việt Nam" vs pháp nhân Nhân Hòa (MST 0111271439); mục cổng thanh toán đã thay Ngân Lượng bằng cổng thực tế; dữ liệu thu thập chưa liệt kê tỉnh/phường/thông tin xuất hoá đơn.
- Vận chuyển: hình thức 3 ai trả phí; "có hoặc không" miễn phí theo sản phẩm chưa rõ; lắp đặt miễn phí không có trong chính sách cũ (thanh khuyến mãi có ghi).
- Trả góp: trả trước 20% vs 30-70%; khung giấy tờ chồng lấn; CMND/hộ khẩu đã lỗi thời.
- Giới thiệu: "4 năm hoạt động" vs thành lập 2014/2020; câu "200++ điểm" lỗi; danh hiệu 2020 một hay hai.
## Bài viết
- Giữ nguyên số liệu y khoa (ngưỡng huyết áp…) và nguồn tham khảo; giá và ngày cập nhật trong bài so sánh giữ như bài cũ, cần kiểm tra lại theo giá hiện hành.
