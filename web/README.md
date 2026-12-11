# Toshiko – cửa hàng đa ngành

Cửa hàng trực tuyến mới của thương hiệu **Toshiko** tại **[toshiko.com.vn](https://toshiko.com.vn)** (tên miền production),
dựng theo mô hình của trang cũ [toshiko.vn](https://toshiko.vn) (vẫn chạy riêng, xem
[Chạy song song với toshiko.vn](#chạy-song-song-với-toshikovn)):
ghế massage, máy chạy bộ, xe đạp tập, phòng xông hơi, thiết bị hỗ trợ người già và người khuyết tật,
máy massage nhỏ, máy làm đá (bán và cho thuê), xe nâng điện (bán, cho thuê, báo giá) và pin xe nâng (bán, cho thuê).

> **Nguồn gốc mã nguồn.** Kho mã này ban đầu chỉ chứa client Python gọi API CRM (thư mục gốc, xem
> [../README.md](../README.md)). Cửa hàng trong thư mục `web/` được **viết mới hoàn toàn**; danh mục sản phẩm,
> cửa hàng, trang chính sách và bài viết được **nhập từ trang công khai toshiko.vn** (lệnh `toshiko:snapshot`,
> dữ liệu lưu trong `database/seeders/data/toshiko`).

Tài liệu kỹ thuật chi tiết (mô hình dữ liệu, bản đồ URL, quy ước từng module) nằm ở
[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md). Triển khai máy chủ: [deploy/README.md](deploy/README.md).

## Mục lục

1. [Tính năng](#1-tính-năng)
2. [Công nghệ và yêu cầu](#2-công-nghệ-và-yêu-cầu)
3. [Cài đặt môi trường phát triển](#3-cài-đặt-môi-trường-phát-triển)
4. [Dữ liệu ban đầu (seed)](#4-dữ-liệu-ban-đầu-seed) · [Nội dung viết lại](#nội-dung-viết-lại-chống-trùng-với-toshikovn)
5. [Trang quản trị và phân quyền](#5-trang-quản-trị-và-phân-quyền)
6. [Cổng thanh toán](#6-cổng-thanh-toán)
7. [Tích hợp CRM](#7-tích-hợp-crm)
8. [SEO](#8-seo) · [Chạy song song với toshiko.vn](#chạy-song-song-với-toshikovn)
9. [Hiệu năng](#9-hiệu-năng)
10. [Hàng đợi và bộ lập lịch](#10-hàng-đợi-và-bộ-lập-lịch)
11. [Triển khai](#11-triển-khai)
12. [Kiểm thử](#12-kiểm-thử)
13. [Bản đồ URL](#13-bản-đồ-url)
14. [Danh sách việc trước khi mở bán](#14-danh-sách-việc-trước-khi-mở-bán)
15. [Bảng lệnh artisan của dự án](#15-bảng-lệnh-artisan-của-dự-án)

## 1. Tính năng

**Danh mục và sản phẩm**
- Danh mục hai cấp, nhóm điều hướng "sức khoẻ" và "công nghiệp"; biến thể, thông số, FAQ, thư viện ảnh, thương hiệu.
- Bộ lọc theo nhóm thuộc tính, sắp xếp, tìm kiếm có gợi ý (`/search`), so sánh sản phẩm (`/so-sanh`), sản phẩm đã xem.
- Đánh giá và hỏi đáp trên trang sản phẩm (kiểm duyệt trong admin), flash sale, mã giảm giá.
- Sản phẩm "giá liên hệ" (không có giá niêm yết) chuyển sang luồng báo giá.

**Mua hàng**
- Giỏ hàng, "Mua ngay", thanh toán một trang, mã giảm giá, đặt cọc cho đơn lớn, tra cứu đơn theo mã + số điện thoại.
- Đơn hỗn hợp: hàng bán và hàng thuê trong cùng một giỏ (tiền thuê, tiền cọc và số phải trả ngay được tính riêng).
- Tài khoản khách: đăng ký, đăng nhập, quên mật khẩu, địa chỉ, lịch sử đơn.

**Thanh toán** (mục 6): COD, chuyển khoản VietQR có đối soát tự động, VNPay, MoMo, ZaloPay, PayOS, trả góp (khách gửi yêu cầu, nhân viên gọi lại).

**Cho thuê và B2B**
- Cho thuê máy làm đá, xe nâng điện, pin xe nâng: gói thuê theo tháng, hợp đồng thuê, tiền cọc, nhắc hợp đồng sắp hết hạn.
- Yêu cầu báo giá (`/bao-gia`) và công cụ chọn pin xe nâng (`/chon-pin-xe-nang`).

**Nội dung**
- Tin tức theo chuyên mục, trang CMS (chính sách, hướng dẫn, giới thiệu), cửa hàng/showroom có tìm "gần tôi", banner, form liên hệ và "yêu cầu gọi lại".
- Quản lý chuyển hướng 301 trong admin.

**Quản trị** (Filament 5, `/backend`): sản phẩm, danh mục, đơn hàng, thanh toán, hợp đồng thuê, báo giá, khách tiềm năng, khách hàng, bài viết, banner, mã giảm giá, flash sale, bảng trả góp, người dùng, các trang cài đặt, xuất CSV.

**SEO, hiệu năng, tích hợp**: sitemap, feed sản phẩm, `robots.txt`, `llms.txt`, JSON-LD, lệnh `seo:audit`; cache toàn trang, ảnh WebP theo kích thước, header bảo mật; đẩy đơn / khách tiềm năng / báo giá sang CRM Toshiko.

## 2. Công nghệ và yêu cầu

| Thành phần | Phiên bản |
| --- | --- |
| PHP | **8.3+** với các extension: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd` (bật **WebP**), `intl`, `mbstring`, `openssl`, `pdo_mysql` (hoặc `pdo_sqlite` khi phát triển), `tokenizer`, `xml`, `zip` |
| Framework | Laravel 13, Filament 5 (Livewire 4), Intervention Image 4 |
| Giao diện | Blade, Tailwind CSS 4, Alpine.js, Vite 8 |
| Cơ sở dữ liệu | **MySQL 8 hoặc MariaDB 10.6+** (production); SQLite (phát triển và kiểm thử) |
| Node.js | **20+** (chỉ để build CSS/JS) |
| Khác | Composer 2; Redis 6+ là tuỳ chọn |

Danh sách đầy đủ yêu cầu máy chủ (nginx, Supervisor, cron…) ở [deploy/README.md](deploy/README.md).

## 3. Cài đặt môi trường phát triển

Chạy trong thư mục `web/`:

```bash
composer install
cp .env.example .env
php artisan key:generate

# Cơ sở dữ liệu: mặc định SQLite
touch database/database.sqlite
# (dùng MySQL/MariaDB: sửa khối DB_* trong .env, bỏ DB_CONNECTION=sqlite)

# Đặt ADMIN_EMAIL và (khuyến nghị) ADMIN_PASSWORD trong .env, rồi:
php artisan migrate --seed

php artisan storage:link        # phục vụ ảnh dưới /storage
npm install
npm run build                   # hoặc npm run dev khi sửa giao diện
php artisan serve               # http://localhost:8000
```

Cách ngắn: `composer setup` thực hiện gần đủ các bước trên (không tạo file sqlite, không seed, không `storage:link`).
`composer dev` (tức `php artisan dev`) chạy các tiến trình phát triển đã đăng ký; xem `php artisan dev:list`.

Trong phát triển, `MAIL_MAILER=log` (mail ghi vào `storage/logs`), `QUEUE_CONNECTION=database`
nên cần `php artisan queue:work` để mail và đồng bộ CRM chạy.

## 4. Dữ liệu ban đầu (seed)

`php artisan migrate --seed` (hay `php artisan db:seed`) chạy `DatabaseSeeder`; mọi seeder **chạy lại an toàn** (cập nhật theo slug/mã):

| Seeder | Nội dung |
| --- | --- |
| `AdminUserSeeder` | Tài khoản quản trị đầu tiên từ `ADMIN_EMAIL` / `ADMIN_PASSWORD`. Nếu không đặt mật khẩu, một mật khẩu ngẫu nhiên được **in ra một lần** trên màn hình. Admin đã có thì giữ nguyên mật khẩu. |
| `CatalogStructureSeeder` | Cây danh mục, thương hiệu, nhóm bộ lọc. |
| `ToshikoCatalogSeeder` | Sản phẩm nhập từ toshiko.vn (snapshot JSON); phần chữ lấy từ bản viết lại nếu có (xem dưới). |
| `DemoIndustrialSeeder` | Chỉ khi `SEED_DEMO=true`: sản phẩm công nghiệp **mẫu** (máy làm đá, xe nâng điện, pin xe nâng…). |
| `ContentSeeder` | Cửa hàng, trang chính sách/hướng dẫn, bài viết, bảng trả góp mẫu. Trang và bài viết dùng bản viết lại nếu có; mô tả cửa hàng được viết từ chính dữ liệu của cửa hàng. |

**Lưu ý quan trọng**
- Sản phẩm của `DemoIndustrialSeeder` chỉ là **dữ liệu mẫu** (đánh dấu `is_demo`, mô tả ghi "Sản phẩm mẫu – cập nhật thông số thực tế trước khi mở bán"). Phải thay bằng sản phẩm thật. Production đặt `SEED_DEMO=false`.
- Các bảng trả góp trong `ContentSeeder` (lãi suất, phí, mức trả trước) là **số mẫu**, phải nhập lại theo thoả thuận thật.
- Seeder đọc cấu hình qua `config('site.seed.*')`, nên vẫn đúng khi đã `config:cache`.

**Lệnh nhập dữ liệu từ toshiko.vn** (`app/Console/Commands/Toshiko`):

| Lệnh | Tác dụng |
| --- | --- |
| `php artisan toshiko:snapshot` | Cào trang công khai toshiko.vn (danh mục, sản phẩm, cửa hàng, trang, bài viết) thành các file JSON trong `database/seeders/data/toshiko`. Tuỳ chọn: `--only=`, `--posts=24`, `--refresh`, `--path=`, `--cache=`, `--delay=` (không dưới 1000 ms: lịch sự với máy chủ nguồn). Chỉ cần chạy khi muốn lấy lại dữ liệu mới; bản snapshot hiện tại đã nằm trong kho mã. |
| `php artisan toshiko:download-images` | Tải ảnh được snapshot tham chiếu về `storage/app/public/import/toshiko` và ghi `image-map.json`. Khoảng 1 ảnh/giây. Tuỳ chọn: `--limit=`, `--only=`, `--path=`, `--cache=`, `--delay=`. **Chạy trước khi seed** trên máy chủ thật, để ảnh phục vụ từ chính domain thay vì tải từ toshiko.vn. |
| `php artisan toshiko:import` | Nạp snapshot vào cơ sở dữ liệu (catalog rồi nội dung); `--catalog-only` bỏ qua cửa hàng, trang, bài viết. Chạy lại an toàn. |

Thứ tự khuyến nghị cho máy chủ mới: `toshiko:download-images` → `db:seed --force` → `content:check-duplicates`.

### Nội dung viết lại (chống trùng với toshiko.vn)

toshiko.vn vẫn chạy song song, nên cửa hàng mới **không được lặp lại văn bản** của site cũ (mục
[Chạy song song với toshiko.vn](#chạy-song-song-với-toshikovn), hướng b). Snapshot `database/seeders/data/toshiko` giữ
nguyên (là nguồn dữ kiện: slug, giá, thông số, ảnh, danh mục); phần chữ được thay bằng **file viết lại**:

```
database/seeders/data/rewrite/products/<slug>.json   short_description, description_html, highlights, promotions,
                                                     benefits, warranty_text, faqs[{question, answer}], meta_title, meta_description
database/seeders/data/rewrite/posts/<slug>.json      title, excerpt, content_html, cover_image_alt, meta_title, meta_description
database/seeders/data/rewrite/pages/<slug>.json      title, content_html, meta_title, meta_description
database/seeders/data/rewrite/post_categories/<slug>.json   description, meta_title, meta_description (chuyên mục blog)
```

- Mỗi file một sản phẩm / bài viết / trang, tên file là slug (khớp khoá `slug` trong file). Khi seed, trường có trong file
  thay trường tương ứng của snapshot; trường không có thì giữ bản cũ. HTML viết lại đi qua bộ lọc thẻ như nội dung nhập
  trong admin, rồi qua bước đổi liên kết toshiko.vn thành đường dẫn tương đối như snapshot. `benefits` không được dùng:
  khối "Cam kết dịch vụ" trên trang sản phẩm dựng từ cấu hình danh mục, `warranty_text` và cài đặt đổi trả, không từ
  trường riêng. `cover_image_alt` không được dùng: ảnh bìa bài viết lấy alt từ tiêu đề (đã viết lại).
- Alt ảnh thư viện sản phẩm không lấy từ toshiko.vn: ảnh chính dùng tên sản phẩm, các ảnh sau là
  "<tên sản phẩm> – ảnh N"; file viết lại sản phẩm có thể thêm `image_alts` (danh sách theo thứ tự ảnh, ảnh chính trước).
- Mục **chưa có** file viết lại (sản phẩm, bài viết, trang, chuyên mục blog) vẫn dùng chữ cũ; seeder in cảnh báo kiểu `25/64 products chưa có bản viết lại …`.
- `SEED_REQUIRE_REWRITE=true` (`config('site.seed.require_rewrite')`) bắt buộc: seeder **dừng với lỗi** trước khi ghi gì
  nếu còn mục chưa có bản viết lại. Bật trên production khi bộ viết lại đã đủ. `SEED_REWRITE_PATH` đổi thư mục (dùng cho
  kiểm thử). File JSON hỏng hoặc slug không khớp cũng làm seeder dừng, kèm tên file.
- Mô tả **cửa hàng** không lấy từ toshiko.vn nữa: `Database\Seeders\Support\StoreCopy` viết từ tên, loại (showroom/đại lý),
  địa chỉ, tỉnh/thành, giờ mở cửa, điện thoại của từng cửa hàng, chọn câu theo slug nên các mô tả khác nhau và ổn định
  giữa các lần seed. Tiêu đề/mô tả SEO của trang cửa hàng được dựng từ các trường này (`MetaDefaults::forStore`).
- Danh mục: chữ nằm trong `database/seeders/data/catalog/*.php` (viết riêng cho cửa hàng mới, đã qua kiểm tra trùng).

**Kiểm tra trùng**: `php artisan content:check-duplicates` so nội dung **đang có trong database** (sản phẩm kèm FAQ và
alt ảnh, bài viết, chuyên mục blog, trang, danh mục kèm nội dung cho thuê và FAQ, cửa hàng) với toàn bộ chữ của snapshot toshiko.vn: tách mỗi văn bản
thành chuỗi 5 từ liên tiếp (bỏ thẻ HTML, chữ thường, chuẩn Unicode NFC) và đo **tỷ lệ chuỗi trùng** (mặc định tối đa 10%)
cùng **đoạn trùng liên tiếp dài nhất** (mặc định tối đa 12 từ). Tên sản phẩm/mã model, tên danh mục, tên, địa chỉ, điện
thoại, giờ mở cửa của cửa hàng, tên chuyên mục là dữ kiện nên không bị tính là chép. Lệnh in từng mục (tỷ lệ, đoạn dài nhất và đoạn trùng
với mục không đạt), bảng tổng theo loại, và trả mã thoát 1 khi còn mục trùng.

```
php artisan content:check-duplicates                       # tất cả
php artisan content:check-duplicates --type=products       # products|posts|post-categories|pages|categories|stores
php artisan content:check-duplicates --max-containment=10 --max-run=12 --json
```

Tập chuỗi của snapshot được cache trong `storage/framework/cache/content-duplicates-*.txt` (khoá theo nội dung file
snapshot, tự làm lại khi snapshot đổi). **Quản trị viên nên chạy lệnh sau mỗi lần sửa nội dung** sản phẩm, bài viết,
trang, danh mục, cửa hàng trong admin (nhất là khi dán chữ từ toshiko.vn), và trước khi bật lại lập chỉ mục.

## 5. Trang quản trị và phân quyền

- Địa chỉ: **`/backend`**, trên production là `https://toshiko.com.vn/backend` (đoạn đầu đường dẫn đổi được bằng `ADMIN_PATH`). Đăng nhập bằng `ADMIN_EMAIL` (ví dụ `quantri@toshiko.com.vn`) / mật khẩu của seeder.
- Phân quyền dùng policy theo vai trò (`App\Enums\UserRole`):

| Vai trò | Quyền |
| --- | --- |
| Quản trị viên (`admin`) | Toàn quyền, gồm người dùng và khoá thanh toán |
| Quản lý (`manager`) | Toàn bộ trừ người dùng và khoá bí mật của cổng thanh toán |
| Nhân viên kinh doanh (`sales`) | Đơn hàng, thanh toán, khách, hợp đồng thuê, báo giá, khách tiềm năng; chỉ xem sản phẩm |
| Biên tập nội dung (`content`) | Bài viết, trang, banner; sửa chữ/SEO của sản phẩm, danh mục, thương hiệu; duyệt đánh giá và hỏi đáp; không sửa giá, tồn kho, gói thuê, khuyến mại |

  Ma trận chi tiết: [app/Policies/README.md](app/Policies/README.md).
- Trang cài đặt (menu "Cấu hình"): **Cài đặt chung**, **SEO**, **Tracking**, **Vận chuyển & đặt cọc**, **Thanh toán**, **CRM**. Giá trị nhập ở đây được lưu trong bảng `settings` và **ưu tiên hơn** giá trị `.env`; khoá bí mật được mã hoá bằng `APP_KEY`, không hiển thị lại, để trống ô là giữ nguyên giá trị cũ.

## 6. Cổng thanh toán

> **Cảnh báo trước khi mở bán.** Các cổng được kiểm tra bằng **véc-tơ chữ ký thử** (signed test vectors) và **HTTP giả lập (fake)** trong bộ kiểm thử; **chưa từng gọi thử với cổng thật** (kể cả sandbox) vì mã nguồn được viết khi không có tài khoản merchant. Bắt buộc phải **chạy thử sandbox với tài khoản merchant thật** (thanh toán thành công, huỷ, hết hạn, IPN đến muộn/trùng, số tiền sai) trước khi mở bán. Chỉ nên bật từng cổng sau khi đã thử xong.

Nguyên tắc chung (đọc từ `config/payment.php`, `App\Services\Payment`):
- Số tiền luôn lấy từ đơn hàng ở máy chủ; kết quả được xác nhận theo **chữ ký của cổng** ở endpoint IPN/webhook (trình duyệt quay về chỉ để hiển thị, không tự đánh dấu đã trả tiền); xử lý lặp lại an toàn.
- Một cổng chỉ hiện ở trang thanh toán khi **được bật và đủ thông tin cấu hình**.
- Nơi nhập thông tin: **Admin → Cấu hình → Thanh toán** (`/backend/settings/payments`) hoặc biến `.env`. Mặc định các URL là **sandbox**; khi lên production phải đổi sang URL thật.
- Giao dịch online treo quá `PAYMENT_PENDING_EXPIRE_MINUTES` (30 phút) bị lệnh `payments:expire-pending` (mỗi 10 phút) đánh dấu hết hạn.
- Đơn chọn cổng online (VNPay, MoMo, ZaloPay, payOS) vẫn chưa thanh toán sau `PAYMENT_STALE_ORDER_CANCEL_MINUTES` (120 phút) bị lệnh `orders:cancel-stale` (mỗi 10 phút) tự động huỷ, trả lại tồn kho, suất flash sale và lượt dùng mã giảm giá. Đơn COD, chuyển khoản, trả góp **không** bị tự huỷ (nhân viên gọi xác nhận). Tiền về muộn cho đơn đã huỷ vẫn được ghi nhận; lịch sử đơn ghi rõ cần hoàn tiền cho khách.
- Mọi URL dưới đây dùng `APP_URL` làm gốc; trên production `APP_URL=https://toshiko.com.vn`, nên các URL khai báo với cổng là những URL đầy đủ trong bảng.

| Cổng | Bật / khoá trong `.env` | Return URL (trình duyệt khách) | IPN / webhook URL (máy chủ gọi máy chủ) | Sandbox (mặc định) → production |
| --- | --- | --- | --- | --- |
| **VNPay** | `VNPAY_ENABLED`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_URL` | `https://toshiko.com.vn/payment/vnpay/return` (gửi kèm yêu cầu thanh toán) | `https://toshiko.com.vn/payment/vnpay/ipn` (khai báo IPN URL trong cổng merchant VNPay) | `https://sandbox.vnpayment.vn/paymentv2/vpcpay.html` → `https://pay.vnpay.vn/vpcpay.html` |
| **MoMo** | `MOMO_ENABLED`, `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY`, `MOMO_ENDPOINT`, `MOMO_REQUEST_TYPE` | `https://toshiko.com.vn/payment/momo/return` (gửi kèm yêu cầu) | `https://toshiko.com.vn/payment/momo/ipn` (gửi kèm yêu cầu) | `https://test-payment.momo.vn` → `https://payment.momo.vn` |
| **ZaloPay** | `ZALOPAY_ENABLED`, `ZALOPAY_APP_ID`, `ZALOPAY_KEY1`, `ZALOPAY_KEY2`, `ZALOPAY_ENDPOINT` | `https://toshiko.com.vn/payment/zalopay/return` | `https://toshiko.com.vn/payment/zalopay/ipn` (callback; gửi kèm yêu cầu, cần khớp cấu hình app trong ZaloPay) | `https://sb-openapi.zalopay.vn` → `https://openapi.zalopay.vn` |
| **PayOS** | `PAYOS_ENABLED`, `PAYOS_CLIENT_ID`, `PAYOS_API_KEY`, `PAYOS_CHECKSUM_KEY`, `PAYOS_ENDPOINT` | `https://toshiko.com.vn/payment/payos/return` (dùng cho cả trả về và huỷ) | `https://toshiko.com.vn/payment/payos/ipn`: **đăng ký làm Webhook URL** trong kênh thanh toán PayOS | `https://api-merchant.payos.vn` (một endpoint) |
| **Chuyển khoản ngân hàng** (VietQR) | `PAYMENT_BANK_TRANSFER_ENABLED`, `BANK_NAME`, `BANK_BIN`, `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_NAME`, `BANK_WEBHOOK_SECRET` | – | `POST https://toshiko.com.vn/webhooks/bank-transfer` (khai báo trong SePay) | – |
| **COD** | `PAYMENT_COD_ENABLED` | – | – | – |
| **Trả góp** | `PAYMENT_INSTALLMENT_ENABLED` | – | – | – (khách gửi yêu cầu, nhân viên gọi lại; bảng lãi suất ở Admin → Trả góp) |

Ghi chú theo cổng:
- Với VNPay, MoMo, ZaloPay, URL return/IPN được ứng dụng **gửi kèm mỗi yêu cầu thanh toán** (tính từ `APP_URL`), nhưng nên cấu hình cùng giá trị trong cổng merchant (đặc biệt IPN URL của VNPay). IPN dùng `GET|POST /payment/{gateway}/ipn`, không cần CSRF/session, xác thực bằng chữ ký.
- **Chuyển khoản tự động**: dịch vụ đối soát ngân hàng tương thích **SePay** gọi `POST https://toshiko.com.vn/webhooks/bank-transfer` với header `Authorization: Apikey <BANK_WEBHOOK_SECRET>`. Chưa đặt `BANK_WEBHOOK_SECRET` thì mọi lời gọi bị từ chối. Nội dung chuyển khoản phải chứa mã đơn (hiển thị trên trang đơn kèm mã VietQR). Chỉ giao dịch vào **đúng tài khoản nhận** mới được ghi có: trường `accountNumber` của webhook phải trùng số tài khoản đang cấu hình (`BANK_ACCOUNT_NUMBER` / Admin → Cấu hình → Thanh toán), so theo dãy chữ số (bỏ khoảng trắng, gạch, dấu chấm; số 0 ở đầu vẫn tính). Giao dịch vào tài khoản khác (một tài khoản khác cùng gắn với SePay) hoặc khi chưa cấu hình số tài khoản nhận: webhook vẫn trả `{"success": true}` để SePay không gửi lại, nhưng không ghi có cho đơn nào và ghi cảnh báo `payment.bank_transfer_other_account` / `payment.bank_transfer_no_receiving_account` vào log (chỉ 4 số cuối tài khoản). Số tài khoản, tên, BIN mặc định trong `.env.example` / `config/site.php` là của công ty; kiểm tra lại trước khi mở bán.
- Mỗi webhook/IPN bị giới hạn tần suất (`payment-ipn`). Trang `robots.txt` đã cấm bot vào `/payment/` và `/webhooks/`.
- Test cục bộ không cần cổng thật: toàn bộ `tests/Feature/Payment` dùng HTTP giả (`Http::fake`) và chữ ký tự tính.

## 7. Tích hợp CRM

Đơn hàng, khách tiềm năng (form liên hệ, yêu cầu gọi lại) và yêu cầu báo giá được đẩy sang CRM Toshiko như một **đơn CRM mới** (cùng API với client Python ở thư mục gốc).

| Khoá `.env` | Ý nghĩa |
| --- | --- |
| `CRM_ENABLED` | `false` (mặc định): **không gửi gì** sang CRM. Đặt `true` để bật. |
| `TOSHIKO_CRM_BASE_URL` | Mặc định `https://crm.toshiko.vn` |
| `TOSHIKO_CRM_EMAIL`, `TOSHIKO_CRM_PASSWORD` | Tài khoản đăng nhập CRM (mật khẩu cũng nhập được ở Admin → Cấu hình → CRM, lưu mã hoá) |
| `TOSHIKO_CRM_SOURCE` | Mã nguồn mặc định (`WEB`); nguồn marketing (FB, GG, YT, ZALO, TIKTOK, EMAIL) suy ra từ `utm_source` / `fbclid` / `gclid` theo bảng trong `config/crm.php` |
| `TOSHIKO_CRM_TIMEOUT`, `TOSHIKO_CRM_TOKEN_TTL` | Thời gian chờ HTTP (giây) và thời gian giữ token |

Hoạt động:
- Đẩy bằng **job hàng đợi** (`PushOrderToCrm`, `PushLeadToCrm`, `PushQuoteToCrm`): cần `queue:work` đang chạy. Tối đa 5 lần thử, chờ tăng dần (1, 5, 15, 60 phút). Mỗi lần thử ghi vào bảng `crm_sync_logs`; lỗi hiện ở cột CRM của danh sách đơn trong admin, kèm thao tác "Đẩy lại CRM".
- Lệnh: `php artisan crm:ping` (kiểm tra đăng nhập CRM), `php artisan crm:push {order|lead|quote} {id}` (đẩy ngay, chạy đồng bộ), `php artisan crm:retry-failed [--limit=50]` (chạy hằng giờ trong bộ lập lịch, đẩy lại bản ghi lỗi).
- Chưa kiểm thử với CRM thật: bộ test dùng HTTP giả. Chạy `crm:ping` với tài khoản thật rồi đặt một đơn thử trước khi bật production.

## 8. SEO

| Tính năng | Địa chỉ / lệnh |
| --- | --- |
| Sitemap (chỉ liệt kê trang thật sự phục vụ được; sản phẩm kèm tối đa 5 ảnh) | `/sitemap.xml` (mục lục) → `/sitemap/pages.xml`, `categories.xml`, `products-N.xml`, `posts-N.xml`, `post-categories.xml`, `stores.xml` |
| `robots.txt` (đóng khu riêng tư, nêu rõ các bot AI được phép) | `/robots.txt` |
| `llms.txt` cho trợ lý AI | `/llms.txt` |
| Feed sản phẩm (bỏ qua sản phẩm mẫu) | `/feed/google-merchant.xml`, `/feed/facebook-catalog.xml` |
| RSS tin tức | `/feed/rss.xml` |
| Dữ liệu có cấu trúc JSON-LD | Product/Offer (gồm chính sách vận chuyển, đổi trả), BreadcrumbList, Organization, Article, FAQ… |
| Meta, canonical, Open Graph, `noindex` cho trang lọc/sắp xếp | tự động; tắt lập chỉ mục toàn site bằng Admin → Cấu hình → SEO hoặc `SEO_INDEX_SITE=false` (xem mục dưới) |
| Kiểm tra SEO on-page | `php artisan seo:audit [--limit=200] [--json]`: render từng trang, kiểm title, description, h1, canonical, JSON-LD, ảnh (alt, kích thước), liên kết; trang không trả 200 được báo là lỗi |

Tracking (GTM, GA4, Meta Pixel, TikTok Pixel) cấu hình bằng `TRACKING_*` hoặc Admin → Cấu hình → Tracking.
`GOOGLE_SITE_VERIFICATION` đặt mã xác minh Search Console.

### Chạy song song với toshiko.vn

Cửa hàng này chạy ở **toshiko.com.vn**, trong khi trang cũ **toshiko.vn** vẫn hoạt động riêng. Sản phẩm, trang chính sách
và bài viết của cửa hàng mới được **nhập từ toshiko.vn** (mục 4), nên khi cả hai tên miền cùng được Google lập chỉ mục,
hai trang mang gần như cùng một nội dung: Google chỉ chọn một bản để hiển thị (thường là bản cũ, đã có uy tín), bản còn
lại bị coi là trùng lặp và khó lên hạng. Canonical của cửa hàng mới luôn trỏ về chính nó (`APP_URL`), nên không tự
giải quyết được việc này. Các hướng xử lý, có thể kết hợp:

- **(a) Canonical hoặc 301 từ toshiko.vn sang toshiko.com.vn** khi trang mới thay thế trang cũ: trên **site cũ**, đặt
  `<link rel="canonical" href="https://toshiko.com.vn/...">` cho từng trang tương ứng, hoặc tốt hơn là chuyển hướng 301
  từng URL cũ sang URL mới (ở máy chủ của toshiko.vn, hoặc trỏ DNS toshiko.vn về máy chủ này và thêm khối `server`
  301 trong nginx). Đường dẫn cũ không cùng dạng với đường dẫn mới thì lập bảng chuyển hướng theo từng URL (Admin →
  Chuyển hướng chỉ xử lý đường dẫn trên tên miền của cửa hàng này). Việc này nằm ngoài mã nguồn ở đây.
- **(b) Viết lại nội dung đã nhập**: mô tả sản phẩm, bài viết, trang chính sách trên toshiko.com.vn khác hẳn bản trên
  toshiko.vn (không chỉ đổi vài từ), để hai site không còn là bản sao của nhau. Cách làm trong mã: file viết lại và
  lệnh `content:check-duplicates`, mục [Nội dung viết lại](#nội-dung-viết-lại-chống-trùng-với-toshikovn).
- **(c) Giữ cửa hàng mới ở chế độ `noindex`** cho tới khi nội dung đã khác biệt (b) hoặc đã có chuyển hướng (a): tắt
  **Admin → Cấu hình → SEO → "Cho phép Google lập chỉ mục website"** (khoá cài đặt `seo.index_site`).

Cách `seo.index_site` hoạt động (`App\Support\Seo\SeoData::isNoindex()`, `App\Services\Seo\RobotsTxt`):

- Khi tắt, **mọi trang** gửi thẻ `<meta name="robots" content="noindex, follow">` và `/robots.txt` trả
  `User-agent: *` / `Disallow: /` (chặn mọi bot, kể cả bot AI; không còn dòng `Sitemap:`). Sitemap và feed vẫn truy cập
  được trực tiếp, nhưng bot tuân thủ robots.txt sẽ không thu thập.
- Giá trị lưu trong bảng `settings` được ưu tiên; khi chưa từng lưu trang cài đặt SEO, giá trị lấy từ
  `SEO_INDEX_SITE` trong `.env` (mặc định `true`). Lưu ý: lưu trang Admin → Cấu hình → SEO một lần là giá trị đã được
  ghi vào cơ sở dữ liệu, từ đó đổi `.env` không còn tác dụng, phải đổi trong admin.
- Lưu cài đặt làm mới cache toàn trang ngay; `/robots.txt` gửi `Cache-Control: max-age=3600` nên bot/CDN có thể giữ bản
  cũ tối đa một giờ.
- Vì robots.txt chặn toàn bộ, bot không đọc được thẻ `noindex`: phù hợp cho tên miền **chưa từng được index**
  (trường hợp toshiko.com.vn lúc ra mắt). Nếu trang đã có trong chỉ mục mà muốn gỡ, dùng công cụ xoá URL của Search Console.
- Khi bật lại: kiểm tra `/robots.txt` không còn `Disallow: /`, gửi `https://toshiko.com.vn/sitemap.xml` vào Search Console.

## 9. Hiệu năng

- **Cache toàn trang** (`PageCache`): trang công khai cho khách chưa đăng nhập, header `X-Page-Cache: HIT|MISS|BYPASS`. Khoá theo "phiên bản" nên mọi thay đổi nội dung trong admin làm mới tức thì; `PAGE_CACHE_TTL` (900 giây) chỉ giới hạn tuổi tối đa. Tắt bằng `PAGE_CACHE_ENABLED=false`. Cấu hình ở `config/perf.php`.
- **Ảnh**: `/img/{rộng}/{đường-dẫn}` tạo ảnh WebP đúng kích thước một lần rồi nginx phục vụ thẳng từ đĩa (`storage/app/public/_derived`, có thể xoá, tự tạo lại). Cần PHP GD hỗ trợ WebP.
- **Header bảo mật** (HSTS, nosniff, Referrer-Policy, X-Frame-Options, Permissions-Policy). Content-Security-Policy mặc định tắt: thử bằng `CSP_ENABLED=true` + `CSP_REPORT_ONLY=true` (xem `config/perf.php`).
- Lệnh:

| Lệnh | Tác dụng |
| --- | --- |
| `php artisan page-cache:clear` | Làm mới toàn bộ cache trang (dùng sau khi sửa dữ liệu trực tiếp bằng SQL) |
| `php artisan page-cache:warm [--products=50]` | Làm nóng cache: trang chủ, danh mục gốc, trang thuê, sản phẩm xem nhiều |
| `php artisan cache:prune-expired` | Xoá dòng cache hết hạn của driver `database` (chạy 15 phút/lần trong lịch) |

- Khi tải lớn, chuyển cache/session/queue sang Redis: xem [deploy/README.md](deploy/README.md) mục 5.

## 10. Hàng đợi và bộ lập lịch

- **Hàng đợi** (`QUEUE_CONNECTION=database` mặc định) xử lý gửi mail đơn hàng/yêu cầu và đẩy CRM. Phải luôn có `php artisan queue:work` (Supervisor, xem `deploy/supervisor.conf`); không có thì mail và CRM **không được gửi**. Job lỗi: `php artisan queue:failed`, `php artisan queue:retry all`.
- **Bộ lập lịch**: cron chạy `php artisan schedule:run` mỗi phút (`deploy/crontab`). Các tác vụ trong `routes/console.php`:

| Lệnh | Khi nào | Việc |
| --- | --- | --- |
| `payments:expire-pending` | 10 phút/lần | Đóng giao dịch online chưa hoàn tất |
| `orders:cancel-stale` | 10 phút/lần | Huỷ đơn thanh toán online chưa trả tiền quá `PAYMENT_STALE_ORDER_CANCEL_MINUTES` (120 phút), trả lại tồn kho, suất flash sale, lượt mã giảm giá |
| `crm:retry-failed` | hằng giờ (phút 23) | Đẩy lại bản ghi CRM lỗi |
| `rentals:sync-status` | 00:20 | Kích hoạt hợp đồng thuê tới ngày bắt đầu, tính kỳ thanh toán kế tiếp |
| `rentals:remind-expiring` | 08:07 | Mail tổng hợp hợp đồng sắp hết hạn / quá hạn cho quản trị (`--days=7`) |
| `queue:prune-failed --hours=168` | 03:17 | Xoá job lỗi quá 7 ngày |
| `cache:prune-expired` | 15 phút/lần | Dọn cache hết hạn |
| `auth:clear-resets` | 03:37 (admin), 03:41 (khách) | Xoá token đặt lại mật khẩu hết hạn |

## 11. Triển khai

Máy chủ Linux với nginx + PHP-FPM + MySQL, Supervisor, cron; script `deploy/deploy.sh` triển khai theo bản phát hành, đổi symlink nguyên tử và có `--rollback`. Hướng dẫn từng bước, cấu hình mẫu, sao lưu, Redis: **[deploy/README.md](deploy/README.md)**.

Tên miền production: **`toshiko.com.vn`** (`www.toshiko.com.vn` và `http://` chuyển 301 về `https://toshiko.com.vn`, xem `deploy/nginx.conf`).

Các biến `.env` tối thiểu cho production: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://toshiko.com.vn`, `APP_KEY`, khối `DB_*`, `SESSION_SECURE_COOKIE=true`, `SEED_DEMO=false`, `LOG_STACK=daily`, `LOG_LEVEL=warning`, `MAIL_FROM_ADDRESS="no-reply@toshiko.com.vn"`.
Mọi khoá có chú thích tiếng Việt trong [.env.example](.env.example) (bí mật để trống).

## 12. Kiểm thử

Chạy trong `web/`. Bộ test (hơn 1900 test) dùng **SQLite trong bộ nhớ** theo `phpunit.xml`, không cần cấu hình:

```bash
php artisan test
php artisan test --filter=Payment        # một nhóm
vendor/bin/pint --test                    # kiểm tra định dạng (bỏ --test để tự sửa)
```

Kiểm thử trên MariaDB/MySQL: **dùng một cơ sở dữ liệu trống dành riêng cho test**, vì test làm trống dữ liệu (đừng trỏ vào cơ sở dữ liệu đang có dữ liệu thật):

```bash
mariadb -uroot -e "CREATE DATABASE store_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=store_test \
DB_USERNAME=store DB_PASSWORD=store php artisan test
```

(Dùng `DB_CONNECTION=mysql` cho MySQL.) Biến môi trường đặt từ shell được ưu tiên hơn giá trị trong `phpunit.xml`.

Lưu ý phạm vi: test dùng HTTP giả cho cổng thanh toán và CRM; **không có test nào gọi dịch vụ thật** (mục 6, 7). Giao diện đã được duyệt bằng trình duyệt trên máy tính và điện thoại ở bản hiện tại, nhưng không có test trình duyệt tự động.

## 13. Bản đồ URL

Đầy đủ ở mục 3 của [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md). Tóm tắt:

| URL | Nội dung |
| --- | --- |
| `/` | Trang chủ |
| `/{danh-mục}`, `/{danh-mục}/{danh-mục-con}` | Danh mục gốc và con |
| `/{danh-mục}/{sản-phẩm}` | Sản phẩm (URL gốc là danh mục của chính sản phẩm) |
| `/{slug-thuê}`, `/{slug-thuê}/{sản-phẩm}` | Trang thuê và sản phẩm cho thuê (xe nâng điện, máy làm đá, pin) |
| `/search`, `/search/goi-y`, `/so-sanh` | Tìm kiếm, gợi ý, so sánh |
| `/gio-hang`, `/thanh-toan`, `/don-hang/{mã}`, `/tra-cuu-don-hang` | Giỏ hàng, thanh toán, trang đơn, tra cứu đơn |
| `/tra-gop/{sản-phẩm}` | Máy tính và yêu cầu trả góp |
| `/bao-gia`, `/chon-pin-xe-nang` | Báo giá, chọn pin xe nâng |
| `/tin-tuc`, `/tin-tuc/{slug}` | Tin tức: chuyên mục hoặc bài viết |
| `/cua-hang`, `/cua-hang/{slug}` | Hệ thống cửa hàng |
| `/lien-he`, `POST /yeu-cau-goi-lai` | Liên hệ, yêu cầu gọi lại |
| `/tai-khoan/...` | `dang-nhap`, `dang-ky`, `quen-mat-khau`, `don-hang`, `dia-chi`, `thong-tin`, `mat-khau` |
| `/{trang}` | Trang CMS (ví dụ `/chinh-sach-doi-tra`) |
| `/payment/{cổng}/return`, `/payment/{cổng}/ipn`, `/webhooks/bank-transfer` | Thanh toán (mục 6) |
| `/sitemap.xml`, `/robots.txt`, `/llms.txt`, `/feed/*` | SEO (mục 8) |
| `/img/{rộng}/{đường-dẫn}` | Ảnh WebP theo kích thước |
| `/backend` | Quản trị |
| `/up` | Kiểm tra ứng dụng khởi động được |

Các đoạn đầu đường dẫn trên là **slug dành riêng** (`config/site.php` → `reserved_slugs`): danh mục hoặc trang CMS không được đặt trùng.

## 14. Danh sách việc trước khi mở bán

Đánh dấu từng mục trước khi mở bán trên `https://toshiko.com.vn`.

**Dữ liệu và nội dung**
- [ ] `SEED_DEMO=false` trên production; **thay toàn bộ sản phẩm mẫu** (máy làm đá, xe nâng điện, pin xe nâng…) bằng sản phẩm, giá, thông số, ảnh thật.
- [ ] Nhập lại **bảng trả góp** (Admin → Trả góp): lãi suất, phí, mức trả trước đang là số mẫu.
- [ ] Rà soát các trang pháp lý/chính sách thật (giao hàng, bảo hành, đổi trả, bảo mật, hướng dẫn đặt hàng/thanh toán/trả góp): nội dung ban đầu nhập từ toshiko.vn; kiểm tra tên công ty, mã số thuế, địa chỉ, hotline, thời hạn đổi trả (`policy.return_days`) khớp thực tế và khớp dữ liệu có cấu trúc.
- [ ] Chạy `php artisan toshiko:download-images` để ảnh phục vụ từ chính máy chủ (nếu không, ảnh còn trỏ về toshiko.vn, nặng và phụ thuộc site cũ).
- [ ] Kiểm tra cửa hàng/showroom, hotline, Zalo, Facebook trong Admin → Cài đặt chung.
- [ ] **Nội dung trùng lặp**: `php artisan content:check-duplicates` không còn mục trùng; production seed với `SEED_REQUIRE_REWRITE=true` (mục [Nội dung viết lại](#nội-dung-viết-lại-chống-trùng-với-toshikovn)). Sản phẩm và bài viết ban đầu được sao từ toshiko.vn, và toshiko.vn vẫn chạy song song. Chọn cách xử lý ở mục [Chạy song song với toshiko.vn](#chạy-song-song-với-toshikovn) (canonical/301 từ site cũ, viết lại nội dung, hoặc giữ `noindex`); trong lúc chuẩn bị, tắt lập chỉ mục (Admin → Cấu hình → SEO).

**Cấu hình**
- [ ] `APP_URL=https://toshiko.com.vn`; `APP_DEBUG=false`; HTTPS (chứng chỉ cho `toshiko.com.vn` và `www.toshiko.com.vn`) và `SESSION_SECURE_COOKIE=true`.
- [ ] Mật khẩu quản trị mạnh; tạo tài khoản theo vai trò cho nhân viên.
- [ ] **Mail thật** (`MAIL_MAILER`, `MAIL_HOST`/…, `MAIL_FROM_ADDRESS="no-reply@toshiko.com.vn"`, SPF/DKIM cho toshiko.com.vn) và `ORDER_NOTIFY_EMAIL`, `LEAD_NOTIFY_EMAIL`; thử đặt một đơn, kiểm tra mail đến; `queue:work` đang chạy.
- [ ] **Mã theo dõi**: `TRACKING_GTM_ID` / `TRACKING_GA4_ID` / `TRACKING_META_PIXEL_ID` / `TRACKING_TIKTOK_PIXEL_ID`, `GOOGLE_SITE_VERIFICATION`; xác minh `https://toshiko.com.vn` trong Search Console, gửi `https://toshiko.com.vn/sitemap.xml`.
- [ ] **Cổng thanh toán**: nhập thông tin merchant thật, đổi URL sandbox sang production, đăng ký return/IPN/webhook URL `https://toshiko.com.vn/...` (mục 6), **chạy thử sandbox rồi thử giao dịch thật giá trị nhỏ**; kiểm tra tài khoản ngân hàng VietQR và `BANK_WEBHOOK_SECRET`.
- [ ] **CRM**: `CRM_ENABLED=true` sau khi `crm:ping` thành công và đã thử một đơn.
- [ ] Phí vận chuyển, ngưỡng miễn phí, đặt cọc (Admin → Vận chuyển & đặt cọc).

**Vận hành**
- [ ] Cron `schedule:run` và Supervisor `queue:work` đã chạy; `php artisan storage:link` đã chạy (script deploy tự làm).
- [ ] Sao lưu cơ sở dữ liệu và `storage/app/public`, đã thử khôi phục (deploy/README.md mục 4).
- [ ] `php artisan seo:audit` không còn lỗi. Khi đã xử lý trùng nội dung với toshiko.vn: bật lại lập chỉ mục (Admin → Cấu hình → SEO), `https://toshiko.com.vn/robots.txt` không còn `Disallow: /`.
- [ ] Giám sát `https://toshiko.com.vn/up` và một trang thật; xem `storage/logs/`.

## 15. Bảng lệnh artisan của dự án

| Lệnh | Mô tả |
| --- | --- |
| `toshiko:snapshot`, `toshiko:download-images`, `toshiko:import` | Nhập dữ liệu từ toshiko.vn (mục 4) |
| `crm:ping`, `crm:push`, `crm:retry-failed` | CRM (mục 7) |
| `payments:expire-pending` | Hết hạn giao dịch online treo |
| `orders:cancel-stale` | Tự huỷ đơn thanh toán online chưa trả tiền quá hạn, trả lại hàng giữ chỗ |
| `rentals:sync-status`, `rentals:remind-expiring` | Hợp đồng thuê |
| `seo:audit` | Kiểm tra SEO (mục 8) |
| `content:check-duplicates` | Kiểm tra nội dung trong database có trùng chữ của toshiko.vn (chuỗi 5 từ); `--type=` (products, posts, post-categories, pages, categories, stores), `--max-containment=10`, `--max-run=12`, `--json`; mã thoát 1 khi còn mục trùng (mục 4) |
| `page-cache:clear`, `page-cache:warm`, `cache:prune-expired` | Cache (mục 9) |
