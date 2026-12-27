<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MatchController extends Controller
{
    public function __construct(
        private readonly MatchingService $matching,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stock_id' => ['required', 'integer', 'exists:stock_batches,id'],
            'quantity_kg' => ['nullable', 'numeric', 'gt:0'],
            'objective' => ['nullable', 'string', 'in:highest_net,highest_price_per_kg'],
            'area' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->matching->findMatches(
            $request->user(),
            (int) $validated['stock_id'],
            isset($validated['quantity_kg']) ? (float) $validated['quantity_kg'] : null,
            $validated['objective'] ?? 'highest_net',
            $validated['area'] ?? null
        );

        return response()->json(['data' => $result]);
    }
}
