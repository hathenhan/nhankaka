<?php

namespace App\Services\Content;

use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Models\Lead;
use App\Models\Product;
use App\Support\Attribution;
use App\Support\Vn;

/**
 * Creates leads (callback and contact form) with attribution, drops duplicates and fires
 * {@see LeadCreated}. Input is expected to be validated by the Form Requests.
 */
final class LeadService
{
    /**
     * The same phone asking about the same product again inside this window is not stored twice.
     */
    public const DUPLICATE_WINDOW_MINUTES = 10;

    public function __construct(private readonly Attribution $attribution) {}

    /**
     * @param  array{phone: string, name?: ?string, message?: ?string, product_id?: int|string|null, source?: ?string, page_url?: ?string, email?: ?string}  $data
     * @return array{lead: Lead, created: bool}
     */
    public function create(LeadType $type, array $data): array
    {
        $phone = (string) Vn::normalizePhone($data['phone']);
        $productId = $this->activeProductId($data['product_id'] ?? null);

        $existing = Lead::query()
            ->where('type', $type->value)
            ->where('phone', $phone)
            ->when($productId === null, fn ($query) => $query->whereNull('product_id'), fn ($query) => $query->where('product_id', $productId))
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return ['lead' => $existing, 'created' => false];
        }

        $attribution = $this->attribution->toArray();
        $source = $this->cleanSource($data['source'] ?? null);

        $lead = Lead::create([
            ...$attribution,
            'type' => $type,
            'name' => $this->text($data['name'] ?? null, 120),
            'phone' => $phone,
            'email' => $this->text($data['email'] ?? null, 190),
            'message' => $this->text($data['message'] ?? null, 2000),
            'product_id' => $productId,
            'page_url' => $this->text($data['page_url'] ?? null, 2000),
            'source' => $source ?? ($attribution['source'] ?? Attribution::SOURCE),
        ]);

        LeadCreated::dispatch($lead);

        return ['lead' => $lead, 'created' => true];
    }

    /**
     * A product id that does not point to an active product is dropped, not an error.
     */
    private function activeProductId(mixed $id): ?int
    {
        if (! is_numeric($id) || (int) $id < 1) {
            return null;
        }

        return Product::query()->active()->whereKey((int) $id)->value('id');
    }

    private function cleanSource(?string $source): ?string
    {
        $source = strtolower(trim((string) $source));
        $source = preg_replace('/[^a-z0-9_\-]/', '', $source) ?? '';

        return $source === '' ? null : substr($source, 0, 50);
    }

    private function text(?string $value, int $limit): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
