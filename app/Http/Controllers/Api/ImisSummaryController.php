<?php

namespace App\Http\Controllers\Api;

use App\Enums\FormKind;
use App\Http\Controllers\Controller;
use App\Models\PcrForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * IPCRS's summary for the IMIS Executive Dashboard: totals only, in the IMIS
 * summary feed format (version 1, new-imis docs/executive-feed.md). IMIS calls
 * it every 30 minutes with the key generated in IMIS as a bearer token
 * (IMIS_FEED_KEY). Breakdowns are by form kind or status, never by person
 * (RA 10173). The figures are starters until management agrees which ones to track.
 */
class ImisSummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = (string) config('services.imis.feed_key');
        abort_if($key === '', 404);
        abort_unless(hash_equals($key, (string) $request->bearerToken()), 401);

        $year = now()->year;
        $thisYear = fn () => PcrForm::query()->whereYear('period_start', $year);

        $ipcrs = $thisYear()->ofKind(FormKind::Ipcr);
        $ipcrTotal = (clone $ipcrs)->count();
        $ipcrApproved = (clone $ipcrs)->whereIn('status', ['approved', 'completed'])->count();

        $byStatus = (clone $ipcrs)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $metrics = [
            [
                'key' => 'ipcr.filed',
                'label' => "IPCRs for {$year}",
                'value' => $ipcrTotal,
                'unit' => 'count',
                'period' => (string) $year,
                'breakdown' => $byStatus->map(fn ($n, $status) => ['label' => ucfirst(str_replace('_', ' ', $status)), 'value' => (int) $n])->values()->all(),
            ],
            [
                'key' => 'ipcr.approved_rate',
                'label' => "IPCRs approved for {$year}",
                'value' => $ipcrTotal > 0 ? round($ipcrApproved / $ipcrTotal * 100, 1) : 0,
                'unit' => 'percent',
                'period' => (string) $year,
            ],
            [
                'key' => 'forms.awaiting_review',
                'label' => 'Forms waiting for review',
                'value' => PcrForm::query()->where(fn ($s) => $s->where('status', 'for_approval')->orWhere('accomplishment_status', 'for_approval'))->count(),
                'unit' => 'count',
            ],
        ];

        return response()->json([
            'version' => 1,
            'generated_at' => now()->toIso8601String(),
            'metrics' => $metrics,
        ]);
    }
}
