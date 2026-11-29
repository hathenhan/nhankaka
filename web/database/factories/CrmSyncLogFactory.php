<?php

namespace Database\Factories;

use App\Models\CrmSyncLog;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Default: a successful push of a lead.
 *
 * @extends Factory<CrmSyncLog>
 */
class CrmSyncLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'syncable_type' => (new Lead)->getMorphClass(),
            'syncable_id' => Lead::factory(),
            'action' => 'create_order',
            'request' => ['PhoneNumber' => '0981580000', 'CustomerName' => 'Nguyễn Văn An', 'Address' => 'Hà Nội', 'Source' => 'web'],
            'response' => ['status_code' => 200, 'message' => 'OK'],
            'http_status' => 200,
            'success' => true,
            'error' => null,
        ];
    }

    public function forSyncable(Model $model): static
    {
        return $this->state([
            'syncable_type' => $model->getMorphClass(),
            'syncable_id' => $model->getKey(),
        ]);
    }

    public function failed(string $error = 'CRM trả về lỗi 500'): static
    {
        return $this->state([
            'response' => ['status_code' => 500, 'message' => 'Internal Server Error'],
            'http_status' => 500,
            'success' => false,
            'error' => $error,
        ]);
    }
}
