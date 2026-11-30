<?php

namespace Tests\Feature\Design;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class UiComponentsTest extends TestCase
{
    private function paginator(int $current, int $total = 240, int $perPage = 12): LengthAwarePaginator
    {
        return new LengthAwarePaginator(range(1, $perPage), $total, $perPage, $current, ['path' => '/ghe-massage', 'query' => ['mau' => 'den']]);
    }

    // ---------------------------------------------------------------
    // Pagination
    // ---------------------------------------------------------------

    public function test_pagination_renders_a_window_with_previous_and_next(): void
    {
        $html = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(10)]);

        $this->assertStringContainsString('aria-label="Phân trang"', $html);
        $this->assertStringContainsString('Trang trước', $html);
        $this->assertStringContainsString('Trang sau', $html);
        $this->assertStringContainsString('Trang 10 / 20', $html);
        $this->assertMatchesRegularExpression('#<a href="/ghe-massage\?mau=den&amp;page=9" rel="prev"#', $html);
        $this->assertMatchesRegularExpression('#<a href="/ghe-massage\?mau=den&amp;page=11" rel="next"#', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"><span class="sr-only">Trang </span>10</span>#', $html);

        // Window: 1 2 … 9 10 11 … 19 20
        foreach ([1, 2, 9, 11, 19, 20] as $page) {
            $this->assertStringContainsString('page='.$page.'"', $html);
        }

        foreach ([3, 8, 12, 18] as $page) {
            $this->assertStringNotContainsString('page='.$page.'"', $html);
        }

        $this->assertSame(2, substr_count($html, '…'));
    }

    public function test_pagination_fills_a_gap_of_one_page_instead_of_an_ellipsis(): void
    {
        $html = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(4)]);

        // 1 2 3 4 5 … 19 20: page 3 is shown, no ellipsis on the left.
        $this->assertStringContainsString('page=3"', $html);
        $this->assertSame(1, substr_count($html, '…'));

        // 1 2 3 4 5 6 … 19 20 for page 5: the single hidden page between 2 and 4 is shown too.
        $five = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(5)]);

        $this->assertStringContainsString('page=3"', $five);
        $this->assertSame(1, substr_count($five, '…'));
    }

    public function test_pagination_disables_previous_on_the_first_and_next_on_the_last_page(): void
    {
        $first = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(1)]);
        $last = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(20)]);

        $this->assertStringNotContainsString('rel="prev"', $first);
        $this->assertStringContainsString('rel="next"', $first);
        $this->assertMatchesRegularExpression('#aria-disabled="true">\s*<svg[^>]*>.*?</svg>\s*Trang trước#s', $first);

        $this->assertStringContainsString('rel="prev"', $last);
        $this->assertStringNotContainsString('rel="next"', $last);
    }

    public function test_pagination_is_hidden_for_a_single_page(): void
    {
        $html = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $this->paginator(1, total: 8)]);

        $this->assertSame('', trim($html));
    }

    public function test_it_is_the_default_paginator_view(): void
    {
        $this->assertSame('components.ui.pagination', Paginator::$defaultView);

        $html = (string) $this->paginator(2)->links();

        $this->assertStringContainsString('aria-label="Phân trang"', $html);
        $this->assertStringContainsString('Trang 2 / 20', $html);
    }

    public function test_a_simple_paginator_shows_previous_and_next_only(): void
    {
        $paginator = new Paginator(range(1, 13), 12, 2, ['path' => '/tin-tuc']);

        $html = Blade::render('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $paginator]);

        $this->assertStringContainsString('href="/tin-tuc?page=1" rel="prev"', $html);
        $this->assertStringContainsString('href="/tin-tuc?page=3" rel="next"', $html);
        $this->assertStringNotContainsString('aria-current', $html);
    }

    // ---------------------------------------------------------------
    // Breadcrumb
    // ---------------------------------------------------------------

    public function test_breadcrumb_links_every_item_but_the_last(): void
    {
        $html = Blade::render('<x-ui.breadcrumb :items="$items" />', ['items' => [
            ['Trang chủ', '/'],
            ['name' => 'Ghế massage', 'url' => '/ghe-massage'],
            ['Ghế massage <T90>', '/ghe-massage/t90'],
        ]]);

        $this->assertStringContainsString('aria-label="Đường dẫn"', $html);
        $this->assertMatchesRegularExpression('#<a href="/"[^>]*>Trang chủ</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/ghe-massage"[^>]*>Ghế massage</a>#', $html);
        $this->assertStringNotContainsString('href="/ghe-massage/t90"', $html);
        $this->assertMatchesRegularExpression('#<span class="text-muted truncate"\s+aria-current="page"\s*>Ghế massage &lt;T90&gt;</span>#', $html);
        $this->assertSame(3, substr_count($html, '<li'));
    }

    public function test_breadcrumb_renders_nothing_without_items(): void
    {
        $this->assertSame('', trim(Blade::render('<x-ui.breadcrumb :items="[]" />')));
    }

    // ---------------------------------------------------------------
    // Button
    // ---------------------------------------------------------------

    public function test_button_is_a_link_with_href_and_a_button_without(): void
    {
        $link = Blade::render('<x-ui.button href="/gio-hang" variant="cta" size="xl">Mua ngay</x-ui.button>');
        $button = Blade::render('<x-ui.button type="submit" variant="primary" data-test="1">Gửi</x-ui.button>');

        $this->assertMatchesRegularExpression('#^\s*<a\s+href="/gio-hang"#', $link);
        $this->assertStringContainsString('bg-cta', $link);
        $this->assertStringContainsString('text-ink', $link);
        $this->assertStringContainsString('min-h-14', $link);
        $this->assertStringContainsString('Mua ngay', $link);
        $this->assertStringNotContainsString('<button', $link);

        $this->assertMatchesRegularExpression('#^\s*<button\s+type="submit"#', $button);
        $this->assertStringContainsString('bg-brand', $button);
        $this->assertStringContainsString('data-test="1"', $button);
        $this->assertDoesNotMatchRegularExpression('/\sdisabled[\s=>]/', $button);
    }

    public function test_every_button_variant_and_size_has_its_own_classes(): void
    {
        $seen = [];

        foreach (['primary', 'cta', 'outline', 'ghost', 'danger'] as $variant) {
            foreach (['sm', 'md', 'lg', 'xl'] as $size) {
                $html = Blade::render('<x-ui.button :variant="$variant" :size="$size">OK</x-ui.button>', compact('variant', 'size'));
                preg_match('#class="([^"]+)"#', $html, $match);
                $seen[$match[1]] = true;

                $this->assertStringContainsString('min-h-1', $match[1], 'Every size is at least 44px high.');
            }
        }

        $this->assertCount(20, $seen);
    }

    public function test_button_loading_and_disabled_states(): void
    {
        $loading = Blade::render('<x-ui.button loading>Đang xử lý</x-ui.button>');
        $disabledLink = Blade::render('<x-ui.button href="/thanh-toan" disabled>Thanh toán</x-ui.button>');

        $this->assertStringContainsString('aria-busy="true"', $loading);
        $this->assertMatchesRegularExpression('/\sdisabled[\s=>]/', $loading);
        $this->assertStringContainsString('animate-spin', $loading);

        $this->assertStringContainsString('aria-disabled="true"', $disabledLink);
        $this->assertStringContainsString('tabindex="-1"', $disabledLink);
        $this->assertStringNotContainsString('href="/thanh-toan"', $disabledLink);
    }

    // ---------------------------------------------------------------
    // Rating, FAQ, alert, modal, prose
    // ---------------------------------------------------------------

    public function test_rating_shows_value_and_count_and_hides_without_reviews(): void
    {
        $html = Blade::render('<x-ui.rating :value="4.5" :count="1240" />');

        $this->assertStringContainsString('4,5', $html);
        $this->assertStringContainsString('(1.240', $html);
        $this->assertStringContainsString('trên 5 sao', $html);

        $this->assertSame('', trim(Blade::render('<x-ui.rating :value="0" :count="0" />')));
        $this->assertSame('', trim(Blade::render('<x-ui.rating :value="4.9" :count="0" />')));
    }

    public function test_faq_is_a_details_accordion_and_escapes_plain_answers(): void
    {
        $html = Blade::render('<x-ui.faq :items="$items" />', ['items' => [
            ['Giao hàng bao lâu?', "Từ 1 đến 3 ngày.\n<b>Miễn phí</b> toàn quốc."],
            ['q' => 'Có trả góp không?', 'a' => 'Có, trả góp 0%.'],
            ['question' => 'Bỏ qua vì thiếu trả lời', 'answer' => ''],
        ]]);

        $this->assertSame(2, substr_count($html, '<details'));
        $this->assertSame(1, substr_count($html, ' open'));
        $this->assertStringContainsString('Giao hàng bao lâu?', $html);
        $this->assertStringContainsString('&lt;b&gt;Miễn phí&lt;/b&gt;', $html);
        $this->assertStringContainsString("<br />\n", $html);
        $this->assertStringNotContainsString('Bỏ qua vì thiếu trả lời', $html);

        $this->assertSame('', trim(Blade::render('<x-ui.faq :items="[]" />')));
        $this->assertStringContainsString('<b>đậm</b>', Blade::render('<x-ui.faq :items="$items" html />', ['items' => [['Hỏi?', '<b>đậm</b>']]]));
    }

    public function test_alert_announces_errors_and_modal_is_a_labelled_dialog(): void
    {
        $error = Blade::render('<x-ui.alert type="error" title="Lỗi">Thanh toán thất bại.</x-ui.alert>');
        $info = Blade::render('<x-ui.alert>Miễn phí vận chuyển.</x-ui.alert>');
        $modal = Blade::render('<x-ui.modal name="demo" title="Xác nhận">Nội dung<x-slot:footer>Chân</x-slot:footer></x-ui.modal>');

        $this->assertStringContainsString('role="alert"', $error);
        $this->assertStringContainsString('role="status"', $info);

        $this->assertStringContainsString('x-data="modal(\'demo\')"', $modal);
        $this->assertStringContainsString('role="dialog"', $modal);
        $this->assertStringContainsString('aria-modal="true"', $modal);
        $this->assertStringContainsString('aria-labelledby="modal-demo-title"', $modal);
        $this->assertStringContainsString('id="modal-demo-title"', $modal);
        $this->assertStringContainsString('aria-label="Đóng"', $modal);
        $this->assertStringContainsString('x-cloak', $modal);
        $this->assertStringContainsString('Chân', $modal);
    }

    public function test_prose_prints_trusted_html_inside_the_prose_class(): void
    {
        $html = Blade::render('<x-ui.prose :html="$html" class="mt-4" />', ['html' => '<h2>Tiêu đề</h2><table><tr><td>1</td></tr></table>']);

        $this->assertStringContainsString('class="prose-content mt-4"', $html);
        $this->assertStringContainsString('<h2>Tiêu đề</h2><table>', $html);
    }

    // ---------------------------------------------------------------
    // Forms
    // ---------------------------------------------------------------

    public function test_input_renders_label_required_mark_hint_and_passthrough_attributes(): void
    {
        $html = Blade::render('<x-form.input name="phone" label="Số điện thoại" type="tel" required hint="Để xác nhận đơn." inputmode="tel" autocomplete="tel" placeholder="0981 580 000" />');

        $this->assertStringContainsString('<label for="f-phone"', $html);
        $this->assertStringContainsString('Số điện thoại', $html);
        $this->assertStringContainsString('aria-hidden="true">*</span>', $html);
        $this->assertStringContainsString('type="tel"', $html);
        $this->assertStringContainsString('name="phone"', $html);
        $this->assertStringContainsString('id="f-phone"', $html);
        $this->assertStringContainsString('required', $html);
        $this->assertStringContainsString('inputmode="tel"', $html);
        $this->assertStringContainsString('autocomplete="tel"', $html);
        $this->assertStringContainsString('aria-describedby="f-phone-hint"', $html);
        $this->assertStringContainsString('id="f-phone-hint"', $html);
        $this->assertStringNotContainsString('aria-invalid="true"', $html);
        $this->assertStringNotContainsString('-error"', $html);
    }

    public function test_input_shows_the_error_of_the_bag_and_the_old_value(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['address.line' => ['Vui lòng nhập địa chỉ.']]));
        $this->app['session.store']->flashInput(['address' => ['line' => '12 Nguyễn <Trãi>'], 'email' => 'cu@example.com']);
        $this->app['request']->setLaravelSession($this->app['session.store']);

        // The web middleware shares the error bag with every view, components included.
        View::share('errors', $errors);

        $html = Blade::render('<x-form.input name="address[line]" label="Địa chỉ" value="mặc định" hint="Số nhà, tên đường" />');

        $this->assertStringContainsString('name="address[line]"', $html);
        $this->assertStringContainsString('id="f-address-line"', $html);
        $this->assertStringContainsString('value="12 Nguyễn &lt;Trãi&gt;"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="f-address-line-hint f-address-line-error"', $html);
        $this->assertStringContainsString('<p id="f-address-line-error"', $html);
        $this->assertStringContainsString('Vui lòng nhập địa chỉ.', $html);

        $password = Blade::render('<x-form.input name="email" type="password" label="Mật khẩu" />');

        $this->assertStringNotContainsString('cu@example.com', $password, 'A password field never gets the old input back.');
    }

    public function test_select_marks_the_selected_option_and_supports_groups(): void
    {
        $html = Blade::render('<x-form.select name="province_code" label="Tỉnh" :options="$options" value="ha-noi" placeholder="Chọn tỉnh" required />', [
            'options' => ['Miền Bắc' => ['ha-noi' => 'Hà Nội', 'hai-phong' => 'Hải Phòng'], 'Miền Nam' => ['ho-chi-minh' => 'TP. Hồ Chí Minh']],
        ]);

        $this->assertStringContainsString('<optgroup label="Miền Bắc">', $html);
        $this->assertStringContainsString('<option value="">Chọn tỉnh</option>', $html);
        $this->assertMatchesRegularExpression('#<option value="ha-noi"\s+selected\s*>Hà Nội</option>#', $html);
        $this->assertSame(1, substr_count($html, ' selected'));
        $this->assertStringContainsString('<label for="f-province-code"', $html);
    }

    public function test_textarea_checkbox_and_radio_render_their_state(): void
    {
        $textarea = Blade::render('<x-form.textarea name="note" label="Ghi chú" value="Giao giờ hành chính" rows="3" error="Quá dài." />');
        $checkbox = Blade::render('<x-form.checkbox name="wants_vat_invoice" label="Xuất hoá đơn" checked hint="Nhập ở bước sau" />');
        $radioOn = Blade::render('<x-form.radio name="payment_method" value="cod" label="Thanh toán khi nhận hàng" checked card />');
        $radioOff = Blade::render('<x-form.radio name="payment_method" value="vnpay" label="VNPay" />');

        $this->assertStringContainsString('rows="3"', $textarea);
        $this->assertStringContainsString('>Giao giờ hành chính</textarea>', $textarea);
        $this->assertStringContainsString('aria-invalid="true"', $textarea);
        $this->assertStringContainsString('Quá dài.', $textarea);

        $this->assertStringContainsString('type="checkbox"', $checkbox);
        $this->assertStringContainsString('value="1"', $checkbox);
        $this->assertStringContainsString('checked', $checkbox);
        $this->assertStringContainsString('aria-describedby="f-wants-vat-invoice-1-hint"', $checkbox);

        $this->assertStringContainsString('id="f-payment-method-cod"', $radioOn);
        $this->assertStringContainsString('checked', $radioOn);
        $this->assertStringContainsString('has-checked:border-brand', $radioOn);
        $this->assertStringNotContainsString('checked', str_replace('has-checked', '', $radioOff));
    }

    public function test_old_input_decides_checkbox_and_radio_after_a_failed_submit(): void
    {
        $this->app['session.store']->flashInput(['filters' => ['4d', 'nhiet'], 'payment_method' => 'vnpay', 'name' => 'An']);
        $this->app['request']->setLaravelSession($this->app['session.store']);

        $unchecked = Blade::render('<x-form.checkbox name="wants_vat_invoice" label="Xuất hoá đơn" checked />');
        $inGroup = Blade::render('<x-form.checkbox name="filters[]" value="4d" label="Con lăn 4D" />');
        $notInGroup = Blade::render('<x-form.checkbox name="filters[]" value="3d" label="Con lăn 3D" checked />');
        $radio = Blade::render('<x-form.radio name="payment_method" value="vnpay" label="VNPay" /><x-form.radio name="payment_method" value="cod" label="COD" checked />');

        $this->assertStringNotContainsString(' checked', $unchecked, 'An unchecked box stays unchecked although its default is checked.');
        $this->assertStringContainsString(' checked', $inGroup);
        $this->assertStringNotContainsString(' checked', $notInGroup);
        $this->assertSame(1, substr_count($radio, ' checked'));
        $this->assertMatchesRegularExpression('#value="vnpay"\s+checked#', $radio);
    }

    public function test_qty_stepper_has_labelled_controls(): void
    {
        $html = Blade::render('<x-form.qty name="quantity" :value="2" :max="5" />');

        $this->assertStringContainsString('x-data="qty({ value: 2, min: 1, max: 5 })"', $html);
        $this->assertStringContainsString('aria-label="Giảm số lượng"', $html);
        $this->assertStringContainsString('aria-label="Tăng số lượng"', $html);
        $this->assertStringContainsString('name="quantity"', $html);
        $this->assertStringContainsString('value="2"', $html);
    }
}
