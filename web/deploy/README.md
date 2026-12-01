# Triển khai máy chủ – cửa hàng Toshiko

Thư mục `deploy/` chứa cấu hình mẫu cho một máy chủ Linux (Ubuntu 24.04 / Debian 12) chạy
nginx + PHP-FPM + MySQL. Ứng dụng Laravel nằm trong thư mục `web/` của kho mã.

**Tên miền production: `toshiko.com.vn`** (bản chính, không `www`; `www.toshiko.com.vn` và `http://`
chuyển 301 về `https://toshiko.com.vn`). Trang cũ **toshiko.vn vẫn chạy riêng**, không do cấu hình này
phục vụ; rủi ro trùng nội dung giữa hai tên miền: xem [README.md, "Chạy song song với toshiko.vn"](../README.md#chạy-song-song-với-toshikovn).
Trước khi cấp chứng chỉ, bản ghi DNS `A`/`AAAA` của `toshiko.com.vn` và `www.toshiko.com.vn` phải trỏ về máy chủ.

| Tệp | Cài vào | Vai trò |
| --- | --- | --- |
| `nginx.conf` | `/etc/nginx/sites-available/toshiko.conf` | HTTPS, HTTP/2 + HTTP/3, gzip + brotli, cache dài cho `/build`, `/img`, `/storage`, ảnh đã resize phục vụ thẳng từ đĩa, giới hạn tần suất gửi form, chặn tệp ẩn, chuyển hướng 301 về `https://toshiko.com.vn` |
| `php-fpm.conf` | `/etc/php/8.3/fpm/pool.d/toshiko.conf` | Pool PHP-FPM riêng (socket, số worker, timeout, slowlog) |
| `opcache.ini` | `/etc/php/8.3/fpm/conf.d/99-toshiko-opcache.ini` | OPcache cho production (JIT tắt, preload tuỳ chọn) |
| `supervisor.conf` | `/etc/supervisor/conf.d/toshiko.conf` | 2 tiến trình `queue:work` (đồng bộ CRM, gửi mail) |
| `crontab` | `crontab -u www-data deploy/crontab` | Bộ lập lịch Laravel (`schedule:run` mỗi phút) |
| `deploy.sh` | chạy trên máy chủ | Triển khai không gián đoạn theo từng bản phát hành, có `--rollback` |

## 1. Yêu cầu máy chủ

- **PHP 8.3** (CLI + FPM) với các extension: `ctype`, `curl`, `dom`,
  `fileinfo`, `filter`, `gd` (có hỗ trợ **WebP**, JPEG, PNG – dùng để tạo ảnh WebP), `intl`
  (Filament), `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`, `opcache`; thêm `redis`
  (hoặc dùng thư viện `predis`) nếu dùng Redis. Kiểm tra: `php -m` và `php -r 'var_dump(gd_info()["WebP Support"]);'`.
- **MySQL 8.0+** (hoặc MariaDB 10.6+), bảng mã `utf8mb4` / collation `utf8mb4_unicode_ci`.
- **nginx ≥ 1.25.1** (cần cho `http2 on;` và HTTP/3 `quic`). Brotli cần module `ngx_brotli`
  (`apt install libnginx-mod-http-brotli-filter libnginx-mod-http-brotli-static`); không có thì xoá
  hai khối `brotli*` trong `nginx.conf`, gzip vẫn hoạt động. HTTP/3 cần mở cổng **UDP 443** trên tường lửa.
- **Composer 2**, **Node.js 20+** và npm (chỉ để build CSS/JS khi triển khai).
- **Supervisor** (chạy hàng đợi) và **cron**.
- **Redis 6+** – *tuỳ chọn*, khuyến nghị khi có nhiều truy cập (xem mục 5).
- Tối thiểu 2 vCPU / 4 GB RAM cho web + MySQL trên cùng máy.

## 2. Cài đặt lần đầu

```bash
# 1. Người dùng và thư mục
sudo mkdir -p /var/www/toshiko/{releases,shared/storage}
sudo chown -R deploy:www-data /var/www/toshiko
sudo chmod -R g+rwX /var/www/toshiko/shared

# 2. Cơ sở dữ liệu
sudo mysql -e "CREATE DATABASE toshiko CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'toshiko'@'localhost' IDENTIFIED BY 'MẬT_KHẨU_MẠNH';
  GRANT ALL PRIVILEGES ON toshiko.* TO 'toshiko'@'localhost';"

# 3. Tệp .env dùng chung (lấy mẫu từ web/.env.example rồi sửa)
cp web/.env.example /var/www/toshiko/shared/.env
nano /var/www/toshiko/shared/.env
```

Các giá trị bắt buộc trong `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://toshiko.com.vn      # đúng scheme + host công khai (khoá page cache, URL tuyệt đối, URL return/IPN dựa vào đây)
APP_KEY=                            # tạo bằng: php artisan key:generate --show
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=toshiko
DB_USERNAME=toshiko
DB_PASSWORD=...
SESSION_SECURE_COOKIE=true
MAIL_FROM_ADDRESS="no-reply@toshiko.com.vn"
SEO_INDEX_SITE=false                # mặc định ban đầu: chưa cho index khi toshiko.vn còn chạy cùng nội dung (xem README.md)
PAGE_CACHE_ENABLED=true
PAGE_CACHE_TTL=900
SEED_DEMO=false                     # không nạp sản phẩm mẫu (đánh dấu "Sản phẩm mẫu") vào dữ liệu thật
LOG_STACK=daily                     # mỗi ngày một tệp log, giữ 14 ngày (LOG_DAILY_DAYS); `single` không bao giờ xoay vòng
LOG_LEVEL=warning
# CSP_ENABLED=true + CSP_REPORT_ONLY=true để thử chính sách bảo mật nội dung (xem config/perf.php)
# TRUSTED_PROXIES=            # để trống khi nginx + PHP-FPM cùng máy (cấu hình mẫu này)
```

`TRUSTED_PROXIES`: mặc định ứng dụng **không tin** header `X-Forwarded-For/Host/Proto` của bất kỳ ai, vì
giới hạn tần suất (đăng nhập, tra cứu đơn hàng, form) tính theo IP của khách. Chỉ khi đặt một bộ cân
bằng tải hoặc CDN phía trước mới khai báo địa chỉ của nó (IP hoặc dải CIDR, cách nhau bằng dấu phẩy);
dùng `*` khi máy chủ chỉ nhận kết nối từ proxy đó và proxy ghi đè `X-Forwarded-For`.

Thông tin cổng thanh toán (VNPay, MoMo, ZaloPay, PayOS…), CRM, mail: xem `config/payment.php`,
`config/crm.php` – có thể nhập trong trang quản trị (lưu mã hoá).

```bash
# 4. Cấu hình hệ thống
sudo cp web/deploy/php-fpm.conf   /etc/php/8.3/fpm/pool.d/toshiko.conf
sudo cp web/deploy/opcache.ini    /etc/php/8.3/fpm/conf.d/99-toshiko-opcache.ini
sudo cp web/deploy/nginx.conf     /etc/nginx/sites-available/toshiko.conf
sudo ln -s /etc/nginx/sites-available/toshiko.conf /etc/nginx/sites-enabled/
sudo cp web/deploy/supervisor.conf /etc/supervisor/conf.d/toshiko.conf
sudo crontab -u www-data web/deploy/crontab

# 5. Chứng chỉ HTTPS (Let's Encrypt)
sudo mkdir -p /var/www/letsencrypt
# (lần đầu nginx chưa có chứng chỉ: tạm bỏ hai khối `server` 443 hoặc dùng `--standalone` khi nginx dừng)
sudo certbot certonly --webroot -w /var/www/letsencrypt --cert-name toshiko.com.vn -d toshiko.com.vn -d www.toshiko.com.vn

# 6. Triển khai bản đầu tiên
REPO=git@github.com:CHU_SO_HUU/KHO_MA.git web/deploy/deploy.sh

# 7. Dữ liệu ban đầu và tài khoản quản trị (chỉ lần đầu)
cd /var/www/toshiko/current/web
# Tải ảnh sản phẩm, bài viết, cửa hàng từ toshiko.vn về ổ `public` TRƯỚC khi seed (khoảng 1 ảnh/giây):
# ảnh đã tải được phục vụ qua /img/{rộng}/… (WebP, đúng kích thước). Ảnh còn nằm ở toshiko.vn được tải
# nguyên bản 1200–1500px cho ô 80–330px: trang chủ trên di động tải ~2 MB ảnh thay vì vài trăm KB.
php artisan toshiko:download-images
ADMIN_EMAIL=quantri@toshiko.com.vn php artisan db:seed --force   # tạo tài khoản admin; mật khẩu ngẫu nhiên được in ra một lần
                                                            # (hoặc đặt ADMIN_PASSWORD=... khi chạy lệnh)

sudo nginx -t && sudo systemctl reload nginx php8.3-fpm
sudo supervisorctl reread && sudo supervisorctl update
```

Người dùng `deploy` cần quyền `sudo systemctl reload php8.3-fpm` không hỏi mật khẩu
(`/etc/sudoers.d/toshiko`: `deploy ALL=NOPASSWD: /bin/systemctl reload php8.3-fpm`).

## 3. Cập nhật phiên bản

```bash
REPO=git@github.com:CHU_SO_HUU/KHO_MA.git BRANCH=main /var/www/toshiko/current/web/deploy/deploy.sh
```

`deploy.sh` lần lượt: clone mã vào `releases/<thời-điểm>` → nối `.env` và `storage` dùng chung →
`composer install --no-dev` → `npm ci && npm run build` → `php artisan migrate --force` →
`storage:link` → `optimize` (cache config, route, view, event) → đổi symlink `current` (nguyên tử) →
reload PHP-FPM (xoá OPcache) → `queue:restart` → `page-cache:clear` → `page-cache:warm` → giữ lại 5
bản phát hành gần nhất.

- Lỗi bất kỳ bước nào trước khi đổi `current` thì trang đang chạy không bị ảnh hưởng.
- Quay lại bản trước: `deploy/deploy.sh --rollback` (không hoàn tác migration – vì vậy migration
  luôn nên **bổ sung**: thêm cột / bảng / index, không đổi tên hay xoá trong cùng bản phát hành).
- Sau khi sửa nội dung hàng loạt bằng SQL trực tiếp: `php artisan page-cache:clear`.

## 4. Sao lưu

Cần sao lưu **cơ sở dữ liệu** và **`shared/storage/app/public`** (ảnh tải lên). Thư mục
`_derived/` (ảnh WebP đã resize) có thể bỏ qua – nó được tạo lại khi cần. Giữ riêng một bản `.env`
(chứa `APP_KEY`: mất khoá này thì không đọc được các cấu hình thanh toán đã mã hoá).

```bash
# /etc/cron.d/toshiko-backup – 2:30 hằng đêm, giữ 14 ngày
30 2 * * * deploy mysqldump --single-transaction --quick --routines toshiko | gzip > /backup/db/toshiko-$(date +\%F).sql.gz && find /backup/db -name '*.sql.gz' -mtime +14 -delete
45 2 * * * deploy rsync -a --delete --exclude '_derived/' /var/www/toshiko/shared/storage/app/public/ /backup/uploads/
```

Đưa bản sao lưu ra ngoài máy chủ (rclone lên S3 / Google Drive…) và **thử khôi phục** định kỳ:
`gunzip < toshiko-NGAY.sql.gz | mysql toshiko`.

## 5. Chuyển cache / session / queue sang Redis

Mặc định ứng dụng dùng driver `database` (không cần cài thêm gì). Khi lượng truy cập tăng, Redis
giảm tải cho MySQL rõ rệt: page cache, session và hàng đợi đều đọc/ghi mỗi request.

```bash
sudo apt install redis-server php8.3-redis
sudo systemctl enable --now redis-server
```

Sửa `shared/.env`:

```dotenv
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
```

Sau đó: `php artisan optimize && sudo systemctl reload php8.3-fpm && php artisan queue:restart`.
Trong `supervisor.conf`, worker `queue:work` dùng kết nối mặc định nên không cần sửa. Cấu hình Redis
nên đặt `maxmemory 512mb` và `maxmemory-policy allkeys-lru` (page cache tự hết hạn theo
`PAGE_CACHE_TTL`). Có thể để riêng page cache trên một store khác bằng `PAGE_CACHE_STORE=<tên store>`.
Job đang chờ trong bảng `jobs` cũ cần chạy hết trước khi đổi (`php artisan queue:work --stop-when-empty`).

## 6. Hiệu năng & kiểm tra nhanh

- Trang công khai cho khách chưa đăng nhập được cache toàn trang: header `X-Page-Cache: HIT|MISS|BYPASS`.
  `curl -sI https://toshiko.com.vn/ | grep -i x-page-cache` (lần 2 phải là `HIT`).
- Ảnh: `/img/{rộng}/{đường-dẫn}` tạo WebP một lần rồi nginx phục vụ thẳng từ
  `storage/app/public/_derived/`. Xoá toàn bộ ảnh đã tạo: `rm -rf shared/storage/app/public/_derived`.
- Header `Link: <…>; rel=preload` cho CSS và 2 font chính – nếu đặt sau Cloudflare, bật
  **Early Hints** để trình duyệt tải trước từ phản hồi 103.
- Header bảo mật (HSTS, nosniff, Referrer-Policy, X-Frame-Options, Permissions-Policy, COOP) do
  Laravel gửi; kiểm tra: `curl -sI https://toshiko.com.vn/ | grep -iE 'strict|x-frame|permissions'`.
- Sức khoẻ: `GET /up` trả 200 khi ứng dụng khởi động được (không kiểm tra cơ sở dữ liệu); giám sát thêm một
  trang thật, ví dụ `curl -fsS https://toshiko.com.vn/lien-he >/dev/null`. Khi `APP_DEBUG=false` mọi lỗi 500 hiện trang
  "Lỗi máy chủ" thân thiện, chi tiết chỉ nằm trong `storage/logs/`.
- Hàng đợi: job lỗi (đã hết số lần thử) nằm ở bảng `failed_jobs`: `php artisan queue:failed`, chạy lại bằng
  `php artisan queue:retry all`, dọn tự động sau 7 ngày. Một đơn chưa đẩy được sang CRM hiện biểu tượng lỗi kèm nội dung
  ở cột CRM của danh sách đơn trong trang quản trị (thao tác "Đẩy lại CRM" trên trang đơn). Nếu `queue:work` không chạy, mail đơn hàng và CRM không được gửi.
- Theo dõi: `/var/log/php8.3-fpm-toshiko.slow.log` (request > 3 s), `storage/logs/laravel-NGÀY.log`,
  `supervisorctl status`.
