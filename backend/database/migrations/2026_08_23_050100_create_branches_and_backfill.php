<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('code')->nullable();
                $table->string('phone')->nullable();
                $table->text('address')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['business_id', 'name']);
                $table->unique(['business_id', 'code']);
                $table->index(['business_id', 'is_active']);
            });
        }

        $now = now();
        DB::table('businesses')->orderBy('id')->each(function (object $business) use ($now): void {
            DB::table('branches')->insertOrIgnore([
                'business_id' => $business->id,
                'name' => 'Cabang Utama',
                'code' => 'MAIN',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses', 'business_user'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedBigInteger('branch_id')->nullable()->after('business_id');
                });
            }
        }

        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses'] as $tableName) {
            DB::table($tableName)->whereNull('branch_id')->orderBy('id')->each(function (object $row) use ($tableName): void {
                $branchId = DB::table('branches')->where('business_id', $row->business_id)->value('id');
                DB::table($tableName)->where('id', $row->id)->update(['branch_id' => $branchId]);
            });
        }

        DB::table('business_user')->whereNull('branch_id')->orderBy('id')->each(function (object $row): void {
            $branchId = DB::table('branches')->where('business_id', $row->business_id)->value('id');
            DB::table('business_user')->where('id', $row->id)->update(['branch_id' => $branchId]);
        });

        if (! Schema::hasIndex('inventories', 'inventories_business_id_index')) {
            Schema::table('inventories', fn (Blueprint $table) => $table->index('business_id'));
        }
        if (Schema::hasIndex('inventories', 'inventories_business_id_product_id_unique')) {
            Schema::table('inventories', fn (Blueprint $table) => $table->dropUnique(['business_id', 'product_id']));
        }
        if (! Schema::hasIndex('inventories', 'inventories_branch_id_product_id_unique')) {
            Schema::table('inventories', fn (Blueprint $table) => $table->unique(['branch_id', 'product_id']));
        }

        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses', 'business_user'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            });
        }

        if (! Schema::hasIndex('sales', 'sales_reporting_index')) {
            Schema::table('sales', fn (Blueprint $table) => $table->index(['business_id', 'branch_id', 'status', 'completed_at'], 'sales_reporting_index'));
        }
        if (! Schema::hasIndex('stock_movements', 'stock_branch_history_index')) {
            Schema::table('stock_movements', fn (Blueprint $table) => $table->index(['business_id', 'branch_id', 'product_id', 'created_at'], 'stock_branch_history_index'));
        }
        if (! Schema::hasIndex('expenses', 'expenses_branch_date_index')) {
            Schema::table('expenses', fn (Blueprint $table) => $table->index(['business_id', 'branch_id', 'expense_date'], 'expenses_branch_date_index'));
        }
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table): void {
            $table->dropUnique(['branch_id', 'product_id']);
            $table->unique(['business_id', 'product_id']);
        });
        Schema::table('sales', fn (Blueprint $table) => $table->dropIndex('sales_reporting_index'));
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropIndex('stock_branch_history_index'));
        Schema::table('expenses', fn (Blueprint $table) => $table->dropIndex('expenses_branch_date_index'));

        foreach (['inventories', 'stock_movements', 'sales', 'returns', 'expenses', 'business_user'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('branch_id');
            });
        }
        Schema::dropIfExists('branches');
    }
};
