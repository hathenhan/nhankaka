<?php

namespace App\Http\Controllers\B2b;

use App\Enums\QuoteNeed;
use App\Http\Controllers\Controller;
use App\Http\Requests\B2b\StoreQuoteRequest;
use App\Models\QuoteRequest;
use App\Services\B2b\QuoteService;
use App\Support\Provinces;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * /bao-gia: quote request landing page + form, and the thank-you page /bao-gia/cam-on/{code}.
 *
 * The form page is cached, so the prefill from ?product= / ?need= / ?category= happens in the
 * browser (Alpine `quoteForm`); everything is validated again on POST.
 */
class QuoteController extends Controller
{
    public function create(QuoteService $quotes): View
    {
        $faqs = $this->faqs();
        $seo = SeoData::make()
            ->title('Yêu cầu báo giá xe nâng điện, pin xe nâng, máy làm đá')
            ->description('Gửi yêu cầu báo giá xe nâng điện, pin lithium xe nâng, máy làm đá: mua hoặc thuê, báo giá chi tiết trong giờ làm việc, hỗ trợ khảo sát và giao lắp toàn quốc.')
            ->canonical('/bao-gia')
            ->schema(Schema::breadcrumb([['Trang chủ', '/'], ['Yêu cầu báo giá', '/bao-gia']]), $this->webPage(), Schema::faq($faqs));

        return view('b2b.quote.create', [
            'seo' => $seo,
            'needs' => QuoteNeed::cases(),
            'products' => $quotes->pickerProducts(),
            'provinces' => Provinces::groupedOptions(),
            'site' => $this->site(),
            'faqs' => $faqs,
        ]);
    }

    public function store(StoreQuoteRequest $request, QuoteService $quotes): RedirectResponse
    {
        if ($request->isSpam()) {
            // Pretend it worked: a bot learns nothing, nothing is stored.
            return redirect('/bao-gia');
        }

        $quote = $quotes->create($request->safe()->except('website'));

        return redirect()->route('quote.thanks', ['quote' => $quote->code]);
    }

    public function thanks(QuoteRequest $quote): Response
    {
        $quote->loadMissing('product');

        $seo = SeoData::make()
            ->title('Đã nhận yêu cầu báo giá '.$quote->code)
            ->description('Toshiko đã nhận yêu cầu báo giá của bạn và sẽ liên hệ trong giờ làm việc.')
            ->canonical('/bao-gia')
            ->noindex();

        // Not `view()->withHeaders()`: on a View that is the magic `with*()` and sets a variable.
        return response()
            ->view('b2b.quote.thanks', [
                'seo' => $seo,
                'quote' => $quote,
                'site' => $this->site(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, ?string>
     */
    private function site(): array
    {
        return [
            'hotline' => Settings::get('site.hotline_sales'),
            'hours' => Settings::get('site.opening_hours'),
            'email' => Settings::get('site.email'),
        ];
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    private function faqs(): array
    {
        return [
            ['q' => 'Bao lâu tôi nhận được báo giá?', 'a' => 'Chuyên viên liên hệ trong giờ làm việc để xác nhận nhu cầu, rồi gửi báo giá chi tiết qua điện thoại, Zalo hoặc email. Yêu cầu gửi ngoài giờ được xử lý vào đầu ngày làm việc tiếp theo.'],
            ['q' => 'Yêu cầu báo giá có mất phí không?', 'a' => 'Không. Báo giá và tư vấn cấu hình hoàn toàn miễn phí, bạn không bắt buộc phải mua hoặc thuê sau khi nhận báo giá.'],
            ['q' => 'Tôi muốn thuê xe nâng hoặc pin ngắn hạn thì sao?', 'a' => 'Chọn nhu cầu "Thuê thiết bị" hoặc "Thuê pin xe nâng" và cho biết thời gian dự kiến. Toshiko có gói thuê theo ngày, tuần và tháng, tiền cọc hoàn lại khi trả thiết bị.'],
            ['q' => 'Báo giá đã gồm vận chuyển và xuất hóa đơn chưa?', 'a' => 'Báo giá ghi rõ từng khoản: thiết bị, vận chuyển, lắp đặt, hướng dẫn vận hành và thuế VAT. Doanh nghiệp được xuất hóa đơn đầy đủ khi cung cấp mã số thuế.'],
            ['q' => 'Tôi chưa biết chọn model nào, có được tư vấn không?', 'a' => 'Có. Hãy mô tả tải trọng, chiều cao nâng, ca làm việc hoặc sản lượng đá cần dùng trong ô nội dung, kỹ thuật viên sẽ đề xuất cấu hình phù hợp và có thể khảo sát tận nơi.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function webPage(): array
    {
        return [
            '@type' => 'WebPage',
            '@id' => Schema::url('/bao-gia').'#webpage',
            'url' => Schema::url('/bao-gia'),
            'name' => 'Yêu cầu báo giá xe nâng điện, pin xe nâng, máy làm đá',
            'inLanguage' => 'vi-VN',
        ];
    }
}
