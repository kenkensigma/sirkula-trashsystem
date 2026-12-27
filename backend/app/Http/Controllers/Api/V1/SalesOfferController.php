<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Agent\AgentConversationService;
use App\Services\Agent\AgentRunService;
use App\Services\SalesOfferService;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesOfferController extends Controller
{
    public function __construct(
        private readonly SalesOfferService $offers,
        private readonly TransactionService $transactions,
        private readonly AgentRunService $agentRuns,
        private readonly AgentConversationService $conversation,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->offers->listOffers(
            $request->user(),
            $request->only(['status', 'buyer_id', 'per_page', 'page'])
        );

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stock_id' => ['required', 'integer', 'exists:stock_batches,id'],
            'buyer_offer_id' => ['required', 'integer', 'exists:buyer_offers,id'],
            'quantity_kg' => ['required', 'numeric', 'gt:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'draft_message' => ['nullable', 'string'],
        ]);

        $offer = $this->offers->createDraft(
            $request->user(),
            (int) $validated['stock_id'],
            (int) $validated['buyer_offer_id'],
            (float) $validated['quantity_kg'],
            (float) ($validated['other_costs'] ?? 0),
            $validated['draft_message'] ?? null
        );

        return response()->json(['data' => $offer], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'data' => $this->offers->getOffer($request->user(), $id),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'buyer_offer_id' => ['sometimes', 'integer', 'exists:buyer_offers,id'],
            'quantity_kg' => ['sometimes', 'numeric', 'gt:0'],
            'price_per_kg' => ['sometimes', 'numeric', 'gt:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['sometimes', 'numeric', 'min:0'],
            'draft_message' => ['sometimes', 'string'],
        ]);

        return response()->json([
            'data' => $this->offers->updateDraft($request->user(), $id, $validated),
        ]);
    }

    public function requestApproval(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'offer_version' => ['nullable', 'integer', 'min:1'],
        ]);

        $res = $this->offers->requestApproval(
            $request->user(),
            $id,
            isset($validated['offer_version']) ? (int) $validated['offer_version'] : null
        );

        return response()->json(['data' => $res]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'offer_version' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->offers->approve(
            $request->user(),
            $id,
            (int) $validated['offer_version'],
            $validated['notes'] ?? null
        );

        $this->agentRuns->syncOfferDecision($request->user(), $res['offer'], $res['approval']);

        return response()->json(['data' => $res]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'offer_version' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->offers->reject(
            $request->user(),
            $id,
            isset($validated['offer_version']) ? (int) $validated['offer_version'] : null,
            $validated['notes'] ?? null
        );

        if ($res['approval']) {
            $this->agentRuns->syncOfferDecision($request->user(), $res['offer'], $res['approval']);
        }

        return response()->json(['data' => $res]);
    }

    public function markSent(Request $request, int $id): JsonResponse
    {
        $offer = $this->offers->markSent($request->user(), $id);

        return response()->json(['data' => $offer]);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'actual_quantity_kg' => ['nullable', 'numeric', 'gt:0'],
            'approval_id' => ['nullable', 'integer', 'exists:approvals,id'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $headerKey = $request->header('Idempotency-Key');
        if (empty($validated['idempotency_key']) && is_string($headerKey) && trim($headerKey) !== '') {
            $validated['idempotency_key'] = trim($headerKey);
        }

        $res = $this->transactions->confirmTransaction($request->user(), $id, $validated);

        return response()->json([
            'data' => $res['transaction'],
            'meta' => [
                'idempotent_replay' => $res['idempotent_replay'],
            ],
        ], $res['idempotent_replay'] ? 200 : 201);
    }

    public function applyBuyerReply(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:update_offer_terms,mark_accepted,mark_rejected,add_note'],
            'payload' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $res = $this->conversation->applyBuyerReply(
            $request->user(),
            $id,
            $validated['action'],
            $validated['payload'] ?? [],
            $validated['idempotency_key'] ?? null
        );

        return response()->json([
            'data' => $res['offer'],
            'meta' => [
                'applied_action' => $res['applied_action'],
                'idempotent_replay' => $res['idempotent_replay'],
            ],
        ]);
    }
}
