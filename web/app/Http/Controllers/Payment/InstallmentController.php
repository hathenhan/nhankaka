<?php

namespace App\Http\Controllers\Payment;

use App\Enums\InstallmentType;
use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Http\Controllers\Controller;
use App\Models\InstallmentPlan;
use App\Models\Lead;
use App\Models\Product;
use App\Services\Catalog\PriceQuote;
use App\Services\Catalog\Pricing;
use App\Services\Payment\Installment\InstallmentCalculator;
use App\Services\Payment\Installment\InstallmentSchedule;
use App\Support\Attribution;
use App\Support\Money;
use App\Support\Provinces;
use App\Support\Seo\SeoData;
use App\Support\Vn;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET|POST /tra-gop/{product:slug} (`installment.show`, `installment.store`):
 * instalment calculator of a product and the request form.
 *
 * The page offers the active instalment plans that admit the product price,
 * shows the schedule of the chosen plan and down payment, and takes a short
 * request (name, phone, province, note). The request is stored as a lead of
 * type "installment" with the full offer in its message; staff call back to
 * complete the application. Every amount is computed on the server from the
 * product price and the plan: the form only sends the plan id and the percent.
 */
class InstallmentController extends Controller
{
    /**
     * Session key of the "request received" state shown after a submit.
     */
    public const FLASH_KEY = 'installment_submitted';

    public function __construct(
        private readonly InstallmentCalculator $calculator,
        private readonly Pricing $pricing,
    ) {}

    public function show(Request $request, Product $product): Response
    {
        $product = $this->visible($product);
        $quote = $this->pricing->quote($product);

        if (! $this->eligible($product, $quote)) {
            return redirect($product->url);
        }

        $plans = $this->calculator->plansFor($quote->price);
        $offers = $this->offers($plans, $quote->price);

        [$selectedPlan, $selectedPercent] = $this->selection($request, $plans);

        $seo = SeoData::make()
            ->title('Mua trả góp '.Vn::inSentence($product->name))
            ->description('Tính số tiền trả góp hằng tháng cho '.$product->name.' qua thẻ tín dụng hoặc công ty tài chính và đăng ký để Toshiko gọi lại hoàn tất hồ sơ.')
            ->canonical(route('installment.show', $product, false))
            ->noindex();

        $root = $product->rootCategory();

        return response()
            ->view('payment.installment.show', [
                'seo' => $seo,
                'product' => $product,
                'quote' => $quote,
                'offers' => $offers,
                'types' => $this->types($plans),
                'selectedPlanId' => $selectedPlan === null ? null : (int) $selectedPlan->getKey(),
                'selectedPercent' => $selectedPercent,
                'documents' => $this->calculator->documentsFor($quote->price),
                'provinces' => Provinces::groupedOptions(),
                'submitted' => $request->session()->get(self::FLASH_KEY),
                'breadcrumb' => array_values(array_filter([
                    ['Trang chủ', '/'],
                    $root === null ? null : [$root->name, $root->url],
                    [$product->name, $product->url],
                    ['Trả góp', null],
                ])),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, Product $product): Response
    {
        $product = $this->visible($product);
        $quote = $this->pricing->quote($product);

        abort_unless($this->eligible($product, $quote), 404);

        $plans = $this->calculator->plansFor($quote->price);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::in($plans->modelKeys())],
            'down_payment_percent' => ['required', 'integer', 'min:0', 'max:99'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! Vn::isValidPhone($value)) {
                    $fail('Số điện thoại không hợp lệ. Ví dụ: 0981 580 000.');
                }
            }],
            'province_code' => ['required', 'string', Rule::in(Provinces::codes())],
            'note' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'string', 'max:255'],
        ], [
            'plan_id.*' => 'Vui lòng chọn một gói trả góp đang áp dụng cho sản phẩm.',
            'down_payment_percent.*' => 'Mức trả trước không hợp lệ.',
            'name.required' => 'Vui lòng nhập họ và tên.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'province_code.*' => 'Vui lòng chọn tỉnh / thành phố.',
        ], [
            'name' => 'họ và tên',
            'phone' => 'số điện thoại',
            'note' => 'ghi chú',
        ]);

        /** @var InstallmentPlan $plan */
        $plan = $plans->find((int) $data['plan_id']);

        try {
            $schedule = $this->calculator->schedule($plan, $quote->price, (int) $data['down_payment_percent']);
        } catch (InvalidArgumentException $e) {
            return $this->invalid($request, 'down_payment_percent', $e->getMessage());
        }

        // Honeypot: a filled "website" field is a bot. It gets the same answer and nothing is stored.
        if (blank($data['website'] ?? null)) {
            $lead = Lead::create([
                'type' => LeadType::Installment,
                'name' => $data['name'],
                'phone' => $data['phone'],
                'message' => $this->message($product, $schedule, (string) $data['province_code'], $data['note'] ?? null),
                'product_id' => $product->getKey(),
                'page_url' => Str::limit(route('installment.show', $product), 250, ''),
                ...app(Attribution::class)->toArray(),
            ]);

            LeadCreated::dispatch($lead);
        }

        $message = 'Toshiko đã nhận đăng ký trả góp của bạn. Nhân viên sẽ gọi lại trong giờ làm việc để hoàn tất hồ sơ.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()
            ->route('installment.show', $product)
            ->with(self::FLASH_KEY, [
                'message' => $message,
                'provider' => $plan->provider,
                'tenor_months' => $plan->tenor_months,
                'monthly_payment' => $schedule->monthlyPayment,
                'down_payment' => $schedule->downPayment,
            ]);
    }

    /**
     * The product as the storefront may show it, with what the page needs.
     */
    private function visible(Product $product): Product
    {
        return Product::query()
            ->active()
            ->with(['category.parent', 'primaryImage', 'activeFlashSaleItem'])
            ->findOrFail($product->getKey());
    }

    private function eligible(Product $product, PriceQuote $quote): bool
    {
        return $product->installment_available
            && $product->allows_sale
            && ! $quote->onRequest
            && $quote->price > 0;
    }

    /**
     * Every plan with the schedules of its down-payment choices, as plain data
     * for the page and its script (the same numbers the server uses on submit).
     *
     * @param  Collection<int, InstallmentPlan>  $plans
     * @return list<array{id: int, provider: string, type: string, tenor: int, zero_interest: bool, interest_label: string, fee_label: string, min_percent: int, schedules: list<array<string, int>>}>
     */
    private function offers(Collection $plans, int $price): array
    {
        return $plans->map(fn (InstallmentPlan $plan): array => [
            'id' => (int) $plan->getKey(),
            'provider' => (string) $plan->provider,
            'type' => $plan->type->value,
            'tenor' => $plan->tenor_months,
            'zero_interest' => $plan->isZeroInterest(),
            'interest_label' => $plan->isZeroInterest() ? '0%' : self::percent($plan->interest_rate_percent).'/tháng',
            'fee_label' => $plan->fee_percent > 0 ? self::percent($plan->fee_percent) : 'Miễn phí',
            'min_percent' => $plan->min_down_payment_percent,
            'schedules' => array_values(array_map(
                static fn (InstallmentSchedule $schedule): array => [
                    'percent' => $schedule->downPaymentPercent,
                    'down' => $schedule->downPayment,
                    'financed' => $schedule->financedAmount,
                    'fee' => $schedule->conversionFee,
                    'interest' => $schedule->totalInterest,
                    'monthly' => $schedule->monthlyPayment,
                    'total' => $schedule->totalPayable,
                    'difference' => $schedule->difference(),
                ],
                $this->calculator->schedules($plan, $price),
            )),
        ])->values()->all();
    }

    /**
     * "1,5%" / "2%": a rate with at most two decimals, Vietnamese decimal comma.
     */
    private static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, ',', '.'), '0'), ',').'%';
    }

    /**
     * Provider types that have at least one plan, in enum order: value => label.
     *
     * @param  Collection<int, InstallmentPlan>  $plans
     * @return array<string, string>
     */
    private function types(Collection $plans): array
    {
        $types = [];

        foreach (InstallmentType::cases() as $type) {
            if ($plans->contains(static fn (InstallmentPlan $plan): bool => $plan->type === $type)) {
                $types[$type->value] = $type->label();
            }
        }

        return $types;
    }

    /**
     * The plan and down payment to show first: what was submitted before (old
     * input), what the query string asks for (`plan`, `down`), else the first plan
     * at its smallest down payment.
     *
     * @param  Collection<int, InstallmentPlan>  $plans
     * @return array{0: InstallmentPlan|null, 1: int}
     */
    private function selection(Request $request, Collection $plans): array
    {
        $planId = $request->old('plan_id', $request->query('plan'));
        $percent = $request->old('down_payment_percent', $request->query('down'));

        $plan = is_numeric($planId) ? $plans->find((int) $planId) : null;
        $plan ??= $plans->first();

        if ($plan === null) {
            return [null, 0];
        }

        $options = $this->calculator->downPaymentOptions($plan);
        $percent = is_numeric($percent) && in_array((int) $percent, $options, true) ? (int) $percent : $options[0];

        return [$plan, $percent];
    }

    private function message(Product $product, InstallmentSchedule $schedule, string $provinceCode, ?string $note): string
    {
        $plan = $schedule->plan;

        $lines = [
            sprintf('Đăng ký trả góp: %s (giá %s)', $product->name, Money::format($schedule->price)),
            sprintf('Hình thức: %s – %s, kỳ hạn %d tháng', $plan->type->label(), $plan->provider, $plan->tenor_months),
            sprintf('Trả trước %d%%: %s', $schedule->downPaymentPercent, Money::format($schedule->downPayment)),
            sprintf('Số tiền trả góp: %s', Money::format($schedule->financedAmount)),
            sprintf('Phí chuyển đổi: %s; lãi: %s', Money::format($schedule->conversionFee), Money::format($schedule->totalInterest)),
            sprintf('Góp mỗi tháng: %s × %d tháng', Money::format($schedule->monthlyPayment), $plan->tenor_months),
            sprintf('Tổng thanh toán: %s (chênh lệch %s so với giá bán)', Money::format($schedule->totalPayable), Money::format($schedule->difference())),
            sprintf('Tỉnh / thành phố: %s', Provinces::name($provinceCode) ?? $provinceCode),
        ];

        if (filled($note)) {
            $lines[] = 'Ghi chú: '.trim((string) $note);
        }

        return implode("\n", $lines);
    }

    private function invalid(Request $request, string $field, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message, 'errors' => [$field => [$message]]], 422);
        }

        return back()->withErrors([$field => $message])->withInput();
    }
}
