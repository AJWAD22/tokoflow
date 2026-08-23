<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): JsonResponse
    {
        $promotions = $request->user()->currentBusiness()->promotions()
            ->with(['product:id,name,sku', 'bonusProduct:id,name,sku'])
            ->latest()->get();

        return $this->success('Daftar promo berhasil diambil', ['promotions' => $promotions]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $promotion = $business->promotions()->create($request->validate($this->rules($business->id)));
        $this->activityLogger->log($request->user(), 'promotion_created', $promotion, "Promo {$promotion->name} dibuat");

        return $this->success('Promo berhasil dibuat', ['promotion' => $promotion], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $business = $request->user()->currentBusiness();
        $promotion = $business->promotions()->findOrFail($id);
        $promotion->update($request->validate($this->rules($business->id)));
        $this->activityLogger->log($request->user(), 'promotion_updated', $promotion, "Promo {$promotion->name} diperbarui");

        return $this->success('Promo berhasil diperbarui', ['promotion' => $promotion->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $promotion = $request->user()->currentBusiness()->promotions()->findOrFail($id);
        $promotion->update(['is_active' => false]);

        return $this->success('Promo berhasil dinonaktifkan');
    }

    private function rules(int $businessId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['item_discount', 'transaction_discount', 'buy_x_get_y'])],
            'product_id' => ['nullable', 'required_if:type,item_discount,buy_x_get_y', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'buy_quantity' => ['nullable', 'required_if:type,buy_x_get_y', 'numeric', 'gt:0', 'decimal:0,3'],
            'bonus_product_id' => ['nullable', 'required_if:type,buy_x_get_y', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'bonus_quantity' => ['nullable', 'required_if:type,buy_x_get_y', 'numeric', 'gt:0', 'decimal:0,3'],
            'discount_type' => ['nullable', 'required_if:type,item_discount,transaction_discount', Rule::in(['percent', 'amount'])],
            'discount_value' => ['nullable', 'required_if:type,item_discount,transaction_discount', 'numeric', 'min:0', 'decimal:0,2'],
            'minimum_total' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function success(string $message, array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
