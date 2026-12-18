<?php

/*
 | CoreStock24 application defaults. Values that an admin can change at run time
 | live in the settings table (see App\Services\Settings); these are their defaults.
 */
return [
    // Released version of this code. Raise it with every release (semantic versioning).
    'version' => '1.0.0',

    // Where users get this version's source code (AGPL-3.0 section 13). Point it at your own repository
    // if you run a modified copy for other people.
    'source_url' => env('CORESTOCK_SOURCE_URL', 'https://github.com/codefotech/CoreStock24'),

    // Public demo or development site: the login page may show the demo account while its default password
    // still works. Off on production installs unless CORESTOCK_DEMO=true.
    'demo' => (bool) env('CORESTOCK_DEMO', env('APP_ENV', 'production') === 'local'),

    // Daily update check (App\Services\UpdateCheck). Empty turns it off for the whole server.
    'update_check_url' => env('CORESTOCK_UPDATE_URL', 'https://updates.codefotech.com/corestock24/check.php'),

    // Fallback base currency until the currencies table is seeded (Admin -> Currencies holds the live list).
    'base_currency' => env('CORESTOCK_CURRENCY', 'USD'),
    'currency_symbol' => env('CORESTOCK_CURRENCY_SYMBOL', '$'),

    // Supported UI languages: name, text direction, date patterns (Carbon) and number separators.
    'locales' => [
        'en' => ['name' => 'English',    'native' => 'English',    'dir' => 'ltr', 'date' => 'M d, Y', 'datetime' => 'M d, Y H:i', 'number' => ['decimal' => '.', 'thousands' => ',']],
        'fr' => ['name' => 'French',     'native' => 'Français',   'dir' => 'ltr', 'date' => 'd/m/Y',  'datetime' => 'd/m/Y H:i',  'number' => ['decimal' => ',', 'thousands' => ' ']],
        'es' => ['name' => 'Spanish',    'native' => 'Español',    'dir' => 'ltr', 'date' => 'd/m/Y',  'datetime' => 'd/m/Y H:i',  'number' => ['decimal' => ',', 'thousands' => '.']],
        'pt' => ['name' => 'Portuguese', 'native' => 'Português',  'dir' => 'ltr', 'date' => 'd/m/Y',  'datetime' => 'd/m/Y H:i',  'number' => ['decimal' => ',', 'thousands' => '.']],
        'da' => ['name' => 'Danish',     'native' => 'Dansk',      'dir' => 'ltr', 'date' => 'd.m.Y',  'datetime' => 'd.m.Y H:i',  'number' => ['decimal' => ',', 'thousands' => '.']],
        'ja' => ['name' => 'Japanese',   'native' => '日本語',      'dir' => 'ltr', 'date' => 'Y/m/d',  'datetime' => 'Y/m/d H:i',  'number' => ['decimal' => '.', 'thousands' => ',']],
        'ko' => ['name' => 'Korean',     'native' => '한국어',      'dir' => 'ltr', 'date' => 'Y.m.d',  'datetime' => 'Y.m.d H:i',  'number' => ['decimal' => '.', 'thousands' => ',']],
        'hi' => ['name' => 'Hindi',      'native' => 'हिन्दी',     'dir' => 'ltr', 'date' => 'd/m/Y',  'datetime' => 'd/m/Y H:i',  'number' => ['decimal' => '.', 'thousands' => ',']],
        'ar' => ['name' => 'Arabic',     'native' => 'العربية',    'dir' => 'rtl', 'date' => 'd/m/Y',  'datetime' => 'd/m/Y H:i',  'number' => ['decimal' => '.', 'thousands' => ',']],
    ],
    'decimals' => 2,

    'settings' => [
        'default_locale' => 'en',               // company-wide language for new users and the login page
        'pricing_method' => 'product',          // product | batch
        'update_prices_on_receive' => '0',      // default state of the markup checkbox on Receive
        'allow_overselling' => '0',             // permission-gated; never for batch items
        'auto_batch_pick' => '1',               // FEFO at checkout
        'block_expired_batches' => '1',
        'expiring_soon_days' => '30',
        'stock_take_uncounted_policy' => 'unchanged', // unchanged | zero
        'blind_count_sheet' => '0',
        'location_aisle_enabled' => '1',
        'location_aisle_label' => 'Aisle',
        'location_rack_enabled' => '1',
        'location_rack_label' => 'Rack',
        'location_shelf_enabled' => '1',
        'location_shelf_label' => 'Shelf',
        'location_bin_enabled' => '1',
        'location_bin_label' => 'Bin',
        'instore_barcode_prefix' => '20',
        'scale_enabled' => '0',
        'scale_prefix' => '21',
        'scale_plu_digits' => '5',
        'scale_skip_digits' => '0',
        'scale_value_digits' => '5',
        'scale_value_decimals' => '3',
        'scale_value_type' => 'weight',        // weight | price
        'sku_format' => 'SKU-{seq:05}',
        'numbering_adjustment' => 'ADJ-{Y}-{seq:04}',
        'numbering_stock_take' => 'COUNT-{store}-{Ym}-{seq:04}',
        'numbering_transfer' => 'TRF-{Y}-{seq:04}',
        'numbering_purchase' => 'PUR-{store}-{Ym}-{seq:04}',
        'numbering_grn' => 'GRN-{store}-{Ym}-{seq:04}',
        'numbering_purchase_return' => 'PRT-{Y}-{seq:04}',
        'numbering_supplier_payment' => 'PAY-{Y}-{seq:04}',
        'numbering_sale' => 'SALE-{store}-{Ym}-{seq:04}',
        'numbering_refund' => 'RFD-{store}-{Ym}-{seq:04}',
        'numbering_supplier' => 'S-{seq:06}',
        'company_name' => 'CoreStock24',
        'company_address' => '',
        'update_check_enabled' => '1',          // daily version check; Settings -> Updates & registration
        'registration_enabled' => '0',          // send the contact below with the check (opt-in)
        'registration_company' => '',
        'registration_email' => '',
    ],
];
