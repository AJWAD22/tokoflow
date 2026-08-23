<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE sales MODIFY status ENUM('draft', 'held', 'completed', 'cancelled', 'voided') NOT NULL DEFAULT 'draft'");
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->text('void_reason')->nullable()->after('note');
            $table->timestamp('voided_at')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['void_reason', 'voided_at']);
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE sales MODIFY status ENUM('draft', 'held', 'completed', 'cancelled') NOT NULL DEFAULT 'draft'");
        }
    }
};
