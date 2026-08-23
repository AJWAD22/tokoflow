<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'product_id']);
        });

        $now = now();
        DB::table('products')
            ->where('track_stock', true)
            ->select(['id', 'business_id'])
            ->orderBy('id')
            ->get()
            ->each(function (object $product) use ($now): void {
                DB::table('inventories')->insertOrIgnore([
                    'business_id' => $product->business_id,
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};
