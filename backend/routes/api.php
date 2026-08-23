<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExpenseCategoryController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'TokoFlow API is running',
    ]);
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/business', [BusinessController::class, 'show']);
    Route::put('/business', [BusinessController::class, 'update']);
    Route::get('/dashboard', [ReportController::class, 'dashboard'])->middleware('permission:dashboard.view');

    Route::get('/reports/sales', [ReportController::class, 'sales'])->middleware('permission:reports.view');
    Route::get('/reports/products', [ReportController::class, 'products'])->middleware('permission:reports.view');
    Route::get('/reports/inventory', [ReportController::class, 'inventory'])->middleware('permission:reports.view');
    Route::get('/reports/expenses', [ReportController::class, 'expenses'])->middleware('permission:reports.view');
    Route::get('/reports/returns', [ReportController::class, 'returns'])->middleware('permission:reports.view');
    Route::get('/reports/payments', [ReportController::class, 'payments'])->middleware('permission:reports.view');
    Route::get('/reports/profit', [ReportController::class, 'profit'])->middleware('permission:reports.profit');
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity.view');

    Route::middleware('owner')->group(function () {
        Route::get('/branches', [BranchController::class, 'index']);
        Route::post('/branches', [BranchController::class, 'store']);
        Route::get('/branches/{branch}', [BranchController::class, 'show']);
        Route::put('/branches/{branch}', [BranchController::class, 'update']);
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy']);
        Route::get('/employees', [EmployeeController::class, 'index']);
        Route::post('/employees', [EmployeeController::class, 'store']);
        Route::get('/employees/{id}', [EmployeeController::class, 'show']);
        Route::put('/employees/{id}', [EmployeeController::class, 'update']);
        Route::delete('/employees/{id}', [EmployeeController::class, 'destroy']);

        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::get('/roles/{id}', [RoleController::class, 'show']);
        Route::put('/roles/{id}', [RoleController::class, 'update']);
        Route::delete('/roles/{id}', [RoleController::class, 'destroy']);
        Route::get('/permissions', [PermissionController::class, 'index']);
    });

    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:categories.view');
    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:categories.manage');
    Route::put('/categories/{id}', [CategoryController::class, 'update'])
        ->middleware('permission:categories.manage');
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])
        ->middleware('permission:categories.manage');

    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:units.view');
    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:units.manage');
    Route::put('/units/{id}', [UnitController::class, 'update'])
        ->middleware('permission:units.manage');
    Route::delete('/units/{id}', [UnitController::class, 'destroy'])
        ->middleware('permission:units.manage');

    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create');
    Route::get('/products/barcode/{barcode}', [ProductController::class, 'findByBarcode'])
        ->middleware('permission:products.view');
    Route::get('/products/{id}', [ProductController::class, 'show'])
        ->middleware('permission:products.view');
    Route::put('/products/{id}', [ProductController::class, 'update'])
        ->middleware('permission:products.edit');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.delete');

    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view');
    Route::get('/inventory/{product}', [InventoryController::class, 'show'])
        ->middleware('permission:inventory.view');
    Route::get('/inventory/{product}/movements', [InventoryController::class, 'movements'])
        ->middleware('permission:inventory.view');
    Route::post('/inventory/{product}/stock-in', [InventoryController::class, 'stockIn'])
        ->middleware('permission:inventory.stock_in');
    Route::post('/inventory/{product}/stock-out', [InventoryController::class, 'stockOut'])
        ->middleware('permission:inventory.stock_out');
    Route::post('/inventory/{product}/damaged', [InventoryController::class, 'damaged'])
        ->middleware('permission:inventory.stock_out');
    Route::post('/inventory/{product}/lost', [InventoryController::class, 'lost'])
        ->middleware('permission:inventory.stock_out');
    Route::post('/inventory/{product}/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:inventory.adjust');
    Route::post('/inventory/{product}/opname', [InventoryController::class, 'opname'])
        ->middleware('permission:inventory.opname');

    Route::get('/sales/products', [SaleController::class, 'products'])
        ->middleware('permission:sales.create');
    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view');
    Route::post('/sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view');
    Route::put('/sales/{sale}', [SaleController::class, 'update'])
        ->middleware('permission:sales.create');
    Route::post('/sales/{sale}/items', [SaleController::class, 'storeItem'])
        ->middleware('permission:sales.create');
    Route::put('/sales/{sale}/items/{item}', [SaleController::class, 'updateItem'])
        ->middleware('permission:sales.create');
    Route::delete('/sales/{sale}/items/{item}', [SaleController::class, 'destroyItem'])
        ->middleware('permission:sales.create');
    Route::post('/sales/{sale}/hold', [SaleController::class, 'hold'])
        ->middleware('permission:sales.hold');
    Route::post('/sales/{sale}/checkout', [SaleController::class, 'checkout'])
        ->middleware('permission:sales.create');
    Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel'])
        ->middleware('permission:sales.cancel');
    Route::put('/sales/{sale}/discount', [SaleController::class, 'discount'])
        ->middleware('permission:sales.discount');
    Route::post('/sales/{sale}/bonus', [SaleController::class, 'bonus'])
        ->middleware('permission:sales.bonus');
    Route::post('/sales/{sale}/apply-promotions', [SaleController::class, 'applyPromotions'])
        ->middleware('permission:sales.discount');
    Route::post('/sales/{sale}/returns', [ReturnController::class, 'store'])
        ->middleware('permission:sales.refund');
    Route::get('/sales/{sale}/returns', [ReturnController::class, 'saleReturns'])
        ->middleware('permission:sales.view');
    Route::get('/returns/{return}', [ReturnController::class, 'show'])
        ->middleware('permission:sales.view');
    Route::post('/sales/{sale}/void', [ReturnController::class, 'void'])
        ->middleware('permission:sales.void');

    Route::middleware('owner')->group(function () {
        Route::get('/promotions', [PromotionController::class, 'index']);
        Route::post('/promotions', [PromotionController::class, 'store']);
        Route::put('/promotions/{id}', [PromotionController::class, 'update']);
        Route::delete('/promotions/{id}', [PromotionController::class, 'destroy']);
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store']);
        Route::put('/expense-categories/{id}', [ExpenseCategoryController::class, 'update']);
        Route::delete('/expense-categories/{id}', [ExpenseCategoryController::class, 'destroy']);
    });
    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])
        ->middleware('permission:expenses.view');
    Route::get('/expenses', [ExpenseController::class, 'index'])
        ->middleware('permission:expenses.view');
    Route::post('/expenses', [ExpenseController::class, 'store'])
        ->middleware('permission:expenses.create');
    Route::get('/expenses/{id}', [ExpenseController::class, 'show'])
        ->middleware('permission:expenses.view');
    Route::put('/expenses/{id}', [ExpenseController::class, 'update'])
        ->middleware('permission:expenses.edit');
    Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])
        ->middleware('permission:expenses.delete');
});
