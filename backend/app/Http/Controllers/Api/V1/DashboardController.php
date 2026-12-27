<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\AuditEvent;
use App\Models\Buyer;
use App\Models\SalesOffer;
use App\Models\StockBatch;
use App\Models\Transaction;
use App\Services\Agent\DashboardInsightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardInsightService $insightService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $bankId = (int) $user->bank_id;

        $batches = StockBatch::with('material')
            ->where('bank_id', $bankId)
            ->get();

        $totalAvailableKg = round((float) $batches->sum('available_kg'), 3);

        $activeBuyersCount = Buyer::where('bank_id', $bankId)->where('active', true)->count();

        $pendingApprovalsCount = Approval::where('status', Approval::STATUS_PENDING)
            ->whereHas('offer', fn ($q) => $q->where('bank_id', $bankId))
            ->count();

        $offersByStatus = SalesOffer::where('bank_id', $bankId)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $transactions = Transaction::where('bank_id', $bankId)->get();

        $recentActivities = AuditEvent::with('actor:id,name')
            ->where('bank_id', $bankId)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'bank' => $user->bank,
                'summary' => [
                    'total_available_kg' => $totalAvailableKg,
                    'batches_count' => $batches->count(),
                    'active_buyers_count' => $activeBuyersCount,
                    'pending_approvals_count' => $pendingApprovalsCount,
                    'completed_transactions_count' => $transactions->count(),
                    'total_net_revenue' => round((float) $transactions->sum('net'), 2),
                ],
                'offers_by_status' => $offersByStatus,
                'stocks' => $batches,
                'recent_activities' => $recentActivities,
                'currency' => config('sirkula.currency', 'IDR'),
                'simulation' => (bool) config('sirkula.simulation_mode', true),
            ],
        ]);
    }

    public function insights(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->insightService->getInsights($request->user()),
        ]);
    }
}
