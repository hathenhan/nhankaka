<?php

namespace App\Http\Controllers\B2b;

use App\Http\Controllers\Controller;
use App\Services\B2b\BatteryFinder;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * /chon-pin-xe-nang: finds forklift batteries by voltage, capacity, technology or forklift model.
 * Filters are plain GET parameters (server rendered, cacheable); a filtered URL is noindex with a
 * canonical to the base page.
 */
class BatteryFinderController extends Controller
{
    public function __invoke(Request $request, BatteryFinder $finder): View
    {
        $result = $finder->search($request);
        $faqs = $this->faqs();

        $seo = SeoData::make()
            ->title('Chọn pin xe nâng điện đúng điện áp, dung lượng')
            ->description('Tìm pin lithium, ắc quy xe nâng theo điện áp, dung lượng, công nghệ hoặc model xe. Xem giá bán, giá thuê pin từ theo tháng và nhận báo giá miễn phí.')
            ->canonical('/chon-pin-xe-nang')
            ->schema(
                Schema::breadcrumb([['Trang chủ', '/'], ['Chọn pin xe nâng', '/chon-pin-xe-nang']]),
                Schema::faq($faqs),
            );

        if ($result['filtered'] || $this->hasUnknownFilters($request)) {
            $seo->noindex();
        }

        return view('b2b.battery.finder', [
            'seo' => $seo,
            'result' => $result,
            'faqs' => $faqs,
            'site' => [
                'hotline' => Settings::get('site.hotline_sales'),
            ],
        ]);
    }

    private function hasUnknownFilters(Request $request): bool
    {
        foreach (BatteryFinder::FILTER_KEYS as $key) {
            if ($request->query($key) !== null && $request->query($key) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    private function faqs(): array
    {
        return [
            ['q' => 'Làm sao biết xe nâng của tôi dùng pin điện áp bao nhiêu?', 'a' => 'Điện áp ghi trên tem pin hoặc tem thân xe, thường là 24V, 48V hoặc 80V. Nếu không thấy tem, hãy gửi model xe cho Toshiko, chúng tôi tra cứu giúp bạn.'],
            ['q' => 'Dung lượng Ah bao nhiêu là đủ cho một ca làm việc?', 'a' => 'Pin phải đủ năng lượng cho cả ca. Xe chạy 8 giờ liên tục cần dung lượng lớn hơn xe chạy ngắt quãng. Pin lithium cho phép sạc cơ hội giữa ca nên cùng ca làm việc có thể chọn dung lượng nhỏ hơn ắc quy axit-chì.'],
            ['q' => 'Có thể thay ắc quy axit-chì bằng pin lithium không?', 'a' => 'Có, nếu điện áp khớp và pin lithium vừa khoang chứa pin của xe. Cần kiểm tra kích thước, giắc cắm và bộ sạc đi kèm. Toshiko khảo sát và lắp đặt trọn gói.'],
            ['q' => 'Tôi có thể thuê pin xe nâng thay vì mua không?', 'a' => 'Có. Pin thuê theo tháng, giá thuê đã gồm bảo trì và thay thế khi lỗi, có đặt cọc hoàn lại khi trả pin. Bấm "Thuê từ" ở mỗi sản phẩm hoặc gửi yêu cầu báo giá.'],
            ['q' => 'Bộ sạc có đi kèm pin không?', 'a' => 'Bộ sạc phải đúng điện áp và dòng sạc của pin. Toshiko tư vấn bộ sạc tương thích với từng loại pin, bạn có thể mua kèm hoặc thuê trọn gói pin và sạc.'],
        ];
    }
}
