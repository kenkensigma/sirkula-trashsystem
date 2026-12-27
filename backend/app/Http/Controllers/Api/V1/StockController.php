<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Agent\PhotoSuggestionService;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PhotoSuggestionService $photoSuggestion,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->inventory->listBatches(
            $request->user(),
            $request->only(['material_id', 'quality', 'per_page', 'page'])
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
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'quality' => ['required', 'string', 'max:100'],
            'available_kg' => ['required', 'numeric', 'gt:0'],
            'location' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $batch = $this->inventory->createBatch($request->user(), $validated);

        return response()->json(['data' => $batch], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $batch = $this->inventory->getBatch($request->user(), $id);

        return response()->json(['data' => $batch]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quality' => ['sometimes', 'string', 'max:100'],
            'location' => ['sometimes', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $batch = $this->inventory->updateBatch($request->user(), $id, $validated);

        return response()->json(['data' => $batch]);
    }

    public function adjust(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'delta_kg' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $batch = $this->inventory->adjustBatch(
            $request->user(),
            $id,
            (float) $validated['delta_kg'],
            $validated['reason']
        );

        return response()->json(['data' => $batch]);
    }

    public function photoSuggestion(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $suggestion = $this->photoSuggestion->suggestFromPhoto($request->file('photo'));

        return response()->json([
            'data' => $suggestion,
        ]);
    }
}
