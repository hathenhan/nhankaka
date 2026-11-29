<?php

namespace App\Http\Controllers\Content;

use App\Enums\LeadType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\CallbackRequest;
use App\Services\Content\LeadService;
use Illuminate\Http\JsonResponse;

/**
 * POST /yeu-cau-goi-lai: callback lead (docs/ARCHITECTURE.md §12).
 */
class LeadController extends Controller
{
    public const MESSAGE = 'Toshiko đã nhận được yêu cầu và sẽ gọi lại cho bạn trong ít phút.';

    public function callback(CallbackRequest $request, LeadService $leads): JsonResponse
    {
        if (! $request->isSpam()) {
            $leads->create(LeadType::Callback, $request->safe()->except('website'));
        }

        return response()->json(['ok' => true, 'message' => self::MESSAGE])
            ->header('Cache-Control', 'no-store');
    }
}
