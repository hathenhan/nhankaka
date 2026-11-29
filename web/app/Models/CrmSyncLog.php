<?php

namespace App\Models;

use Database\Factories\CrmSyncLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One attempt to push an order, quote request or lead to the Toshiko CRM.
 * Never store credentials or tokens in `request` / `response`.
 */
class CrmSyncLog extends Model
{
    /** @use HasFactory<CrmSyncLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'syncable_type',
        'syncable_id',
        'action',
        'request',
        'response',
        'http_status',
        'success',
        'error',
    ];

    protected $attributes = [
        'success' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request' => 'array',
            'response' => 'array',
            'http_status' => 'integer',
            'success' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function syncable(): MorphTo
    {
        return $this->morphTo();
    }
}
