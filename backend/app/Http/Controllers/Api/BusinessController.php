<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('business.view')) {
            return $this->forbidden();
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil toko berhasil diambil',
            'data' => [
                'business' => $request->user()->currentBusiness(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('business.edit')) {
            return $this->forbidden();
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'business_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string'],
        ]);

        $business = $request->user()->currentBusiness();
        $business->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Profil toko berhasil diperbarui',
            'data' => [
                'business' => $business->fresh(),
            ],
        ]);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Anda tidak memiliki permission untuk aksi ini',
        ], 403);
    }
}
