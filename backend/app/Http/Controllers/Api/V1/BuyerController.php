<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BuyerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BuyerController extends Controller
{
    public function __construct(
        private readonly BuyerService $buyers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->buyers->listBuyers(
            $request->user(),
            $request->only(['active', 'area', 'per_page', 'page'])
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
            'name' => ['required', 'string', 'max:255'],
            'area' => ['required', 'string', 'max:255'],
            'contact' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $buyer = $this->buyers->createBuyer($request->user(), $validated);

        return response()->json(['data' => $buyer], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'data' => $this->buyers->getBuyer($request->user(), $id),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'area' => ['sometimes', 'string', 'max:255'],
            'contact' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'data' => $this->buyers->updateBuyer($request->user(), $id, $validated),
        ]);
    }

    public function offers(Request $request, int $id): JsonResponse
    {
        $paginator = $this->buyers->listBuyerOffers(
            $request->user(),
            $id,
            $request->only(['material_id', 'per_page', 'page'])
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

    public function storeOffer(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'quality' => ['required', 'string', 'max:100'],
            'price_per_kg' => ['required', 'numeric', 'gt:0'],
            'min_kg' => ['nullable', 'numeric', 'min:0'],
            'max_kg' => ['nullable', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'source' => ['nullable', 'string', 'max:50'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $offer = $this->buyers->createBuyerOffer($request->user(), $id, $validated);

        return response()->json(['data' => $offer], 201);
    }

    public function updateOffer(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quality' => ['sometimes', 'string', 'max:100'],
            'price_per_kg' => ['sometimes', 'numeric', 'gt:0'],
            'min_kg' => ['sometimes', 'numeric', 'min:0'],
            'max_kg' => ['nullable', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'source' => ['sometimes', 'string', 'max:50'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'data' => $this->buyers->updateBuyerOffer($request->user(), $id, $validated),
        ]);
    }
}
