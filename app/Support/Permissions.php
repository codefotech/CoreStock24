<?php

namespace App\Support;

/**
 * Every permission key the application checks (SRS Section 3.1), grouped for the role editor.
 * Keys follow Hyper POS so roles migrate cleanly.
 */
class Permissions
{
    public static function groups(): array
    {
        return [
            __('Products & catalog') => [
                'products.view' => __('View products and stock'),
                'products.create' => __('Create products'),
                'products.update' => __('Edit products'),
                'products.delete' => __('Delete / deactivate products'),
                'products.import' => __('Import products'),
                'products.export' => __('Export products'),
                'products.update_cost' => __('See and change cost prices, stock value and margin'),
                'taxonomies.manage' => __('Manage categories, brands, units and tax rules'),
                'labels.print' => __('Print labels'),
            ],
            __('Stock') => [
                'products.adjust_stock' => __('Create and post stock adjustments'),
                'stock_takes.create' => __('Start and count stock takes'),
                'stock_takes.post' => __('Post stock takes'),
                'products.transfer_stock' => __('Create and dispatch transfers'),
                'transfers.receive' => __('Receive transfers at the destination'),
                'products.delete_batch' => __('Archive empty batches'),
                'inventory.sell_expired' => __('Sell an expired batch despite the block'),
                'inventory.sell_below_stock' => __('Sell / adjust below available stock (overselling)'),
            ],
            __('Purchasing') => [
                'suppliers.view' => __('View suppliers'),
                'suppliers.create' => __('Create suppliers'),
                'suppliers.update' => __('Edit suppliers'),
                'suppliers.delete' => __('Delete / deactivate suppliers'),
                'purchases.view' => __('View purchases'),
                'purchases.create' => __('Create purchases'),
                'purchases.update' => __('Edit purchases'),
                'purchases.delete' => __('Delete draft purchases'),
                'purchases.receive' => __('Receive goods (adds stock)'),
                'purchase_returns.manage' => __('Create and post purchase returns'),
                'supplier_payments.create' => __('Record supplier payments'),
                'supplier_payments.void' => __('Void supplier payments'),
            ],
            __('Sales') => [
                'sales.view' => __('View sales and refunds'),
                'sales.create' => __('Record sales'),
                'returns.create' => __('Process customer refunds'),
                'returns.create_above_threshold' => __('Approve refunds above the store threshold'),
                'returns.void' => __('Void refunds'),
            ],
            __('Reports') => [
                'reports.view_inventory' => __('Inventory reports'),
                'reports.view_suppliers' => __('Supplier reports'),
                'reports.cross_store' => __('Run reports across all stores'),
                'reports.export' => __('Export reports and lists'),
            ],
            __('Administration') => [
                'stores.manage' => __('Manage stores'),
                'users.manage' => __('Manage users and roles'),
                'settings.manage' => __('Change settings'),
                'audit.view' => __('View the audit log'),
            ],
        ];
    }

    /** Flat list of all keys. */
    public static function all(): array
    {
        $keys = [];
        foreach (self::groups() as $group) {
            $keys = array_merge($keys, array_keys($group));
        }

        return $keys;
    }

    /** Recommended role templates (SRS 3.2). "*" means every permission. */
    public static function roleTemplates(): array
    {
        return [
            'admin' => ['name' => 'Owner / Admin', 'all_stores' => true, 'permissions' => ['*']],
            'inventory_manager' => ['name' => 'Inventory manager', 'all_stores' => false, 'permissions' => [
                'products.view', 'products.create', 'products.update', 'products.delete', 'products.import', 'products.export',
                'products.update_cost', 'taxonomies.manage', 'labels.print',
                'products.adjust_stock', 'stock_takes.create', 'stock_takes.post', 'products.transfer_stock', 'transfers.receive',
                'products.delete_batch', 'suppliers.view', 'purchases.view', 'sales.view',
                'reports.view_inventory', 'reports.export',
            ]],
            'store_keeper' => ['name' => 'Warehouse / store keeper', 'all_stores' => false, 'permissions' => [
                'products.view', 'labels.print', 'purchases.view', 'purchases.receive',
                'products.transfer_stock', 'transfers.receive', 'stock_takes.create', 'suppliers.view',
            ]],
            'purchaser' => ['name' => 'Purchaser', 'all_stores' => false, 'permissions' => [
                'products.view', 'suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.delete',
                'purchases.view', 'purchases.create', 'purchases.update', 'purchases.delete', 'purchases.receive',
                'purchase_returns.manage', 'reports.view_suppliers', 'reports.export',
            ]],
            'accounts' => ['name' => 'Accounts', 'all_stores' => true, 'permissions' => [
                'suppliers.view', 'purchases.view', 'supplier_payments.create', 'supplier_payments.void',
                'reports.view_suppliers', 'reports.export',
            ]],
            'cashier' => ['name' => 'Cashier', 'all_stores' => false, 'permissions' => [
                'products.view', 'sales.view', 'sales.create', 'returns.create',
            ]],
            'auditor' => ['name' => 'Auditor', 'all_stores' => true, 'permissions' => [
                'products.view', 'products.export', 'suppliers.view', 'purchases.view', 'sales.view',
                'reports.view_inventory', 'reports.view_suppliers', 'reports.cross_store', 'reports.export', 'audit.view',
            ]],
        ];
    }
}
