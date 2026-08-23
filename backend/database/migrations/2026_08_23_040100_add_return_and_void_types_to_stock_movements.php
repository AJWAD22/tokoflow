<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE stock_movements MODIFY type ENUM('initial', 'stock_in', 'stock_out', 'adjustment', 'damaged', 'lost', 'stock_opname', 'sale', 'return', 'void') NOT NULL");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE stock_movements MODIFY type ENUM('initial', 'stock_in', 'stock_out', 'adjustment', 'damaged', 'lost', 'stock_opname', 'sale') NOT NULL");
        }
    }
};
