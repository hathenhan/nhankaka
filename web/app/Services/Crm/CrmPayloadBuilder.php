<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Support\Provinces;
use App\Support\Vn;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Turns an order, lead or quote request into the four fields the CRM accepts.
 * Context goes into Address only when the customer gave no address; nothing is invented.
 */
class CrmPayloadBuilder
{
    private const FALLBACK_NAME = 'Khách hàng website';

    public function __construct(private readonly SourceMapper $sources) {}

    /**
     * @return array{PhoneNumber: string, CustomerName: string, Address: string, Source: string}
     */
    public function build(Model $model): array
    {
        [$phone, $name, $address] = match (true) {
            $model instanceof Order => [$model->customer_phone, $model->customer_name, $this->orderAddress($model)],
            $model instanceof Lead => [$model->phone, $model->name, $this->leadAddress($model)],
            $model instanceof QuoteRequest => [$model->phone, $model->customer_name, $this->quoteAddress($model)],
            default => throw new InvalidArgumentException('Loại bản ghi không được hỗ trợ: '.$model::class),
        };

        return [
            'PhoneNumber' => (string) Vn::normalizePhone($phone),
            'CustomerName' => $this->clean($name) ?: self::FALLBACK_NAME,
            'Address' => $address,
            'Source' => $this->sources->for($model),
        ];
    }

    private function orderAddress(Order $order): string
    {
        $address = $this->join([$order->address_line, $order->ward, $order->province_name]);

        return $address !== '' ? $address : 'Đơn hàng '.$order->code;
    }

    private function leadAddress(Lead $lead): string
    {
        $lead->loadMissing('product');

        if ($lead->product !== null) {
            return 'Tư vấn: '.$lead->product->name;
        }

        return $this->clean($lead->page_url) ?? '';
    }

    private function quoteAddress(QuoteRequest $quote): string
    {
        $quote->loadMissing('product');

        $address = 'Báo giá: '.($quote->product?->name ?? $quote->need->label());
        $where = $this->join([$quote->company_name, Provinces::name($quote->province_code)]);

        return $where !== '' ? $address.' - '.$where : $address;
    }

    /**
     * @param  list<?string>  $parts
     */
    private function join(array $parts): string
    {
        return implode(', ', array_filter(array_map($this->clean(...), $parts)));
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? '' : trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : $value;
    }
}
