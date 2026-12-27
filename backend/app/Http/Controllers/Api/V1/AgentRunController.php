<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Agent\AgentIntentParser;
use App\Services\Agent\AgentRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentRunController extends Controller
{
    public function __construct(
        private readonly AgentRunService $agentRuns,
        private readonly AgentIntentParser $intentParser,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->agentRuns->listRuns(
            $request->user(),
            $request->only(['status', 'per_page', 'page'])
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

    public function parseIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instruction' => ['required', 'string', 'min:3', 'max:1000'],
            'stock_id' => ['nullable', 'integer', 'exists:stock_batches,id'],
            'quantity_kg' => ['nullable', 'numeric', 'gt:0'],
            'area' => ['nullable', 'string', 'max:255'],
        ]);

        $parsed = $this->intentParser->parse($request->user(), $validated['instruction'], $validated);

        return response()->json([
            'data' => $parsed,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instruction' => ['required', 'string', 'min:3', 'max:1000'],
            'stock_id' => ['nullable', 'integer', 'exists:stock_batches,id'],
            'quantity_kg' => ['nullable', 'numeric', 'gt:0'],
            'area' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'selected_buyer_offer_id' => ['nullable', 'integer', 'exists:buyer_offers,id'],
        ]);

        $run = $this->agentRuns->startRun($request->user(), $validated);

        return response()->json([
            'data' => array_merge($run->toArray(), [
                'run_id' => $run->id,
            ]),
        ], 202);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $run = $this->agentRuns->getRun($request->user(), $id);

        return response()->json([
            'data' => array_merge($run->toArray(), [
                'run_id' => $run->id,
            ]),
        ]);
    }

    public function input(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['nullable', 'string', 'in:cancel,retry'],
            'stock_id' => ['nullable', 'integer', 'exists:stock_batches,id'],
            'quantity_kg' => ['nullable', 'numeric', 'gt:0'],
            'selected_buyer_offer_id' => ['nullable', 'integer', 'exists:buyer_offers,id'],
            'answer' => ['nullable', 'string', 'max:500'],
        ]);

        $run = $this->agentRuns->provideInput($request->user(), $id, $validated);

        return response()->json([
            'data' => array_merge($run->toArray(), [
                'run_id' => $run->id,
            ]),
        ]);
    }

    public function ask(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $result = $this->agentRuns->askQuestion($request->user(), $id, $validated['question']);

        return response()->json([
            'data' => $result,
        ]);
    }

    public function buyerReply(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $result = $this->agentRuns->analyzeBuyerReply($request->user(), $id, $validated['text']);

        return response()->json([
            'data' => $result,
        ]);
    }

    public function stream(Request $request, int $id): StreamedResponse
    {
        $run = $this->agentRuns->getRun($request->user(), $id);

        return response()->stream(function () use ($run): void {
            foreach ($run->steps as $step) {
                $event = $step->status === 'failed' ? 'failed' : 'step_completed';
                echo "event: {$event}\n";
                echo 'data: '.json_encode($step->toArray())."\n\n";
            }

            $statusEvent = match ($run->status) {
                'needs_input' => 'needs_input',
                'awaiting_approval' => 'awaiting_approval',
                'failed' => 'failed',
                default => 'run_updated',
            };

            echo "event: {$statusEvent}\n";
            echo 'data: '.json_encode([
                'run_id' => $run->id,
                'status' => $run->status,
                'pending_question' => $run->pending_question,
                'pending_offer_id' => $run->pending_offer_id,
                'result_json' => $run->result_json,
            ])."\n\n";

            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
