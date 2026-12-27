<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Material;
use Illuminate\Http\JsonResponse;

class MaterialController extends Controller
{
    public function index(): JsonResponse
    {
        $materials = Material::where('active', true)->orderBy('id')->get();

        return response()->json([
            'data' => $materials,
        ]);
    }
}
