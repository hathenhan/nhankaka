<?php

namespace App\Filament\Exports;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV of leads, one row per lead.
 */
final class LeadCsv
{
    private const HEADINGS = [
        'Ngày tạo', 'Loại', 'Trạng thái', 'Họ tên', 'Điện thoại', 'Email', 'Lời nhắn', 'Sản phẩm', 'Trang',
        'Nguồn', 'utm_source', 'utm_medium', 'utm_campaign', 'Đồng bộ CRM',
    ];

    /**
     * @param  Builder<Lead>  $query
     */
    public static function download(Builder $query, string $filename): StreamedResponse
    {
        return CsvExport::download($filename, self::HEADINGS, static function () use ($query) {
            foreach ($query->clone()->with('product:id,name')->lazyById(500) as $lead) {
                yield [
                    $lead->created_at?->format('d/m/Y H:i'),
                    $lead->type->label(),
                    $lead->status->label(),
                    $lead->name,
                    CsvExport::phone($lead->phone),
                    $lead->email,
                    $lead->message,
                    $lead->product?->name,
                    $lead->page_url,
                    $lead->source,
                    $lead->utm_source,
                    $lead->utm_medium,
                    $lead->utm_campaign,
                    $lead->crm_synced_at === null ? 'Chưa' : 'Đã đồng bộ',
                ];
            }
        });
    }
}
