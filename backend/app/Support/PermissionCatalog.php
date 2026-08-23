<?php

namespace App\Support;

final class PermissionCatalog
{
    public const ALL = [
        'dashboard.view',
        'employees.view',
        'employees.create',
        'employees.edit',
        'employees.delete',
        'roles.view',
        'roles.create',
        'roles.edit',
        'roles.delete',
        'business.view',
        'business.edit',
        'products.view',
        'products.create',
        'products.edit',
        'products.delete',
        'categories.view',
        'categories.manage',
        'units.view',
        'units.manage',
        'inventory.view',
        'inventory.stock_in',
        'inventory.stock_out',
        'inventory.adjust',
        'inventory.opname',
        'sales.view',
        'sales.create',
        'sales.change_price',
        'sales.hold',
        'sales.cancel',
        'sales.discount',
        'sales.bonus',
        'sales.refund',
        'sales.void',
        'expenses.view',
        'expenses.create',
        'expenses.edit',
        'expenses.delete',
        'reports.view',
        'reports.profit',
        'activity.view',
    ];

    private function __construct() {}
}
