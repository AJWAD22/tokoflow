<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses', 'business_user'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses', 'business_user'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_id')->nullable()->change();
            });
        }
    }
};
