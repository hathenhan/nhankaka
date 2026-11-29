# toshiko.vn fixtures

Trimmed copies of real pages of the owner's site, used by `tests/Feature/Seed/ToshikoSnapshot*Test.php`.
The markup is the live markup (unclosed `<source>` in `<picture>`, hidden spec rows in the gallery dialog, …);
only the bulk was cut: inline CSS/JS, SVG paths, header/footer, most cards, most of the long descriptions.

| Fixture | Cut from |
| --- | --- |
| `product-t90.html` | /ghe-massage/ghe-massage-toshiko-t90 |
| `product-p1.html` | /thiet-bi-ho-tro/ghe-nang-ha-da-nang-toshiko-p1 |
| `category-ghe-massage.html` | /ghe-massage (6 of 20 cards kept) |
| `store-nguyen-trai.html` | /cua-hang/toshiko-nguyen-trai |
| `store-list.html` | /cua-hang (3 of 127 cards kept) |
| `page-huong-dan-dat-hang.html` | /huong-dan-dat-hang |
| `post-list.html` | /tin-tuc |
| `post.html` | /tin-tuc/di-bo-nhanh-hay-chay-cham |
| `home.html` | / (header navigation only) |

No customer data: the review list, the Q&A thread and the JSON-LD `review` array were replaced by synthetic
entries ("Khách Hàng Mẫu", "Khách Hỏi Mẫu", 0900 000 000) so the tests can prove the parsers ignore them.
CSRF tokens were replaced by `TESTTOKEN`.
