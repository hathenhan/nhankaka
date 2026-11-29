<?php

namespace App\Models\Concerns;

use App\Models\CrmSyncLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * CRM push bookkeeping shared by orders, quote requests and leads
 * (`crm_order_id`, `crm_synced_at`, `crm_sync_error`, `crm_sync_attempts`).
 *
 * @mixin Model
 */
trait SyncsWithCrm
{
    /**
     * @return MorphMany<CrmSyncLog, $this>
     */
    public function crmSyncLogs(): MorphMany
    {
        return $this->morphMany(CrmSyncLog::class, 'syncable')->latest('id');
    }

    public function isSyncedToCrm(): bool
    {
        return $this->crm_synced_at !== null;
    }

    /**
     * Rows that have not reached the CRM yet.
     */
    public function scopeNotSyncedToCrm(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('crm_synced_at'));
    }
}
