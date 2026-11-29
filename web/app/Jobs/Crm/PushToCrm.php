<?php

namespace App\Jobs\Crm;

use App\Models\CrmSyncLog;
use App\Services\Crm\CrmException;
use App\Services\Crm\CrmPayloadBuilder;
use App\Services\Crm\ToshikoCrmClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Pushes one order, lead or quote request to the CRM as a new CRM order.
 *
 * A no-op unless `crm.enabled`; an already synced record is skipped. Every attempt is
 * written to `crm_sync_logs`; a failure is stored on the record (`crm_sync_error`) and
 * rethrown so the queue retries with backoff. The last error stays for the admin.
 */
abstract class PushToCrm implements ShouldBeUnique, ShouldQueue
{
    use Queueable, SerializesModels;

    public const RESPONSE_LIMIT = 4096;

    public int $tries = 5;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 3600;

    public function __construct(public Model $record)
    {
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function uniqueId(): string
    {
        return $this->record->getMorphClass().':'.$this->record->getKey();
    }

    abstract protected function action(): string;

    public function handle(ToshikoCrmClient $client, CrmPayloadBuilder $payloads): void
    {
        if (! config('crm.enabled') || $this->record->isSyncedToCrm()) {
            return;
        }

        $payload = $payloads->build($this->record);
        $attempts = (int) $this->record->crm_sync_attempts + 1;

        try {
            $response = $client->createOrder(
                $payload['PhoneNumber'],
                $payload['CustomerName'],
                $payload['Address'],
                $payload['Source'],
            );
        } catch (Throwable $e) {
            $this->log($payload, $e instanceof CrmException ? $e->payload : null, $e instanceof CrmException ? $e->status : $client->lastStatus(), false, $e->getMessage());

            $this->record->forceFill([
                'crm_sync_attempts' => $attempts,
                'crm_sync_error' => mb_substr($e->getMessage(), 0, 2000),
            ])->saveQuietly();

            throw $e;
        }

        $this->log($payload, $response, $client->lastStatus(), true, null);

        $this->record->forceFill([
            'crm_order_id' => $this->extractId($response),
            'crm_synced_at' => now(),
            'crm_sync_attempts' => $attempts,
            'crm_sync_error' => null,
        ])->saveQuietly();
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function log(array $payload, mixed $response, ?int $status, bool $success, ?string $error): void
    {
        CrmSyncLog::query()->create([
            'syncable_type' => $this->record->getMorphClass(),
            'syncable_id' => $this->record->getKey(),
            'action' => $this->action(),
            'request' => $payload,
            'response' => $this->trim($response),
            'http_status' => $status,
            'success' => $success,
            'error' => $error === null ? null : mb_substr($error, 0, 2000),
        ]);
    }

    /**
     * Keep the stored response within RESPONSE_LIMIT bytes of JSON.
     *
     * @return array<mixed>|null
     */
    private function trim(mixed $response): ?array
    {
        if ($response === null) {
            return null;
        }

        $response = is_array($response) ? $response : ['raw' => $response];
        $json = (string) json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if (strlen($json) <= self::RESPONSE_LIMIT) {
            return $response;
        }

        return ['truncated' => true, 'body' => mb_strcut($json, 0, self::RESPONSE_LIMIT - 64)];
    }

    private function extractId(mixed $response): ?string
    {
        if (! is_array($response)) {
            return null;
        }

        foreach (['id', 'data.id', 'order_id'] as $path) {
            $value = data_get($response, $path);

            if (is_int($value) || (is_string($value) && trim($value) !== '')) {
                return mb_substr((string) $value, 0, 100);
            }
        }

        return null;
    }
}
