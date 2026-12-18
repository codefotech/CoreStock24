<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\StockException;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\DocumentNumber;
use App\Services\Settings;
use App\Services\UpdateCheck;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** M17 - Inventory settings (FR-SET-01, FR-SET-02). One page, tabs, one PUT. */
class SettingsController extends Controller
{
    public const TABS = ['general' => 'General', 'localization' => 'Language & currency', 'policy' => 'Pricing & stock policy', 'locations' => 'Shelf locations', 'numbering' => 'Numbering', 'barcodes' => 'Barcodes & scale', 'updates' => 'Updates & registration'];

    /** Document types that have a numbering format, in display order. */
    public const DOCUMENT_TYPES = [
        'adjustment' => 'Stock adjustment', 'stock_take' => 'Stock take', 'transfer' => 'Stock transfer', 'purchase' => 'Purchase order',
        'grn' => 'Goods received note', 'purchase_return' => 'Purchase return', 'supplier_payment' => 'Supplier payment',
        'sale' => 'Sale', 'refund' => 'Refund', 'supplier' => 'Supplier code',
    ];

    public const LOCATION_FIELDS = ['aisle' => 'Aisle', 'rack' => 'Rack', 'shelf' => 'Shelf', 'bin' => 'Bin'];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab', ''), self::TABS) ? $request->query('tab') : 'general';
        $settings = Settings::all();
        $store = Store::default() ?? new Store(['code' => 'MAIN']);

        $previews = [];
        foreach (array_keys(self::DOCUMENT_TYPES) as $type) {
            $previews["numbering_{$type}"] = $this->preview((string) ($settings["numbering_{$type}"] ?? ''), $store);
        }
        $previews['sku_format'] = $this->preview((string) ($settings['sku_format'] ?? ''), $store);

        return view('admin.settings.index', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'settings' => $settings,
            'previews' => $previews,
            'documentTypes' => self::DOCUMENT_TYPES,
            'locationFields' => self::LOCATION_FIELDS,
            'previewStore' => $store,
            'update' => [
                'enabled' => UpdateCheck::enabled(),
                'server_off' => (string) config('corestock.update_check_url') === '',
                'url' => (string) config('corestock.update_check_url'),
                'version' => UpdateCheck::version(),
                'available' => UpdateCheck::available(),
                'checked_at' => $settings['update_checked_at'] ?? null,
                'error' => $settings['update_error'] ?? '',
                'payload' => UpdateCheck::payload(),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $tab = array_key_exists($request->input('tab', ''), self::TABS) ? $request->input('tab') : 'general';
        $redirect = redirect()->route('settings.index', ['tab' => $tab]);

        $rules = [
            'company_name' => ['required', 'string', 'max:150'],
            'company_address' => ['nullable', 'string', 'max:1000'],
            'default_locale' => ['required', 'string', Rule::in(array_keys(config('corestock.locales', [])))],
            'pricing_method' => ['required', Rule::in(['product', 'batch'])],
            'update_prices_on_receive' => ['boolean'],
            'allow_overselling' => ['boolean'],
            'auto_batch_pick' => ['boolean'],
            'block_expired_batches' => ['boolean'],
            'expiring_soon_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'stock_take_uncounted_policy' => ['required', Rule::in(['unchanged', 'zero'])],
            'blind_count_sheet' => ['boolean'],
            'sku_format' => ['required', 'string', 'max:60'],
            'instore_barcode_prefix' => ['required', 'digits_between:1,7'],
            'scale_enabled' => ['boolean'],
            'scale_prefix' => ['required', 'digits_between:1,7'],
            'scale_plu_digits' => ['required', 'integer', 'min:1', 'max:10'],
            'scale_skip_digits' => ['required', 'integer', 'min:0', 'max:5'],
            'scale_value_digits' => ['required', 'integer', 'min:1', 'max:8'],
            'scale_value_decimals' => ['required', 'integer', 'min:0', 'max:4'],
            'scale_value_type' => ['required', Rule::in(['weight', 'price'])],
            'update_check_enabled' => ['boolean'],
            'registration_enabled' => ['boolean'],
            'registration_company' => ['nullable', 'string', 'max:150'],
            'registration_email' => ['nullable', 'required_if_accepted:registration_enabled', 'email', 'max:150'],
        ];
        foreach (array_keys(self::LOCATION_FIELDS) as $field) {
            $rules["location_{$field}_enabled"] = ['boolean'];
            $rules["location_{$field}_label"] = ['required', 'string', 'max:30'];
        }
        foreach (array_keys(self::DOCUMENT_TYPES) as $type) {
            $rules["numbering_{$type}"] = ['required', 'string', 'max:60'];
        }

        $data = $request->validate($rules, [
            'registration_email.required_if_accepted' => __('Enter an email to register this installation, or untick registration.'),
        ]);

        // Numbering rules (FR-SET-02) and cross-field checks.
        $errors = [];
        foreach (array_keys(self::DOCUMENT_TYPES) as $type) {
            try {
                DocumentNumber::validateFormat($data["numbering_{$type}"]);
            } catch (StockException $e) {
                $errors["numbering_{$type}"] = __(self::DOCUMENT_TYPES[$type]).': '.$e->getMessage();
            }
        }
        try {
            DocumentNumber::validateFormat($data['sku_format']);
        } catch (StockException $e) {
            $errors['sku_format'] = __('SKU format').': '.$e->getMessage();
        }
        if (str_contains($data['sku_format'], '{store}')) {
            $errors['sku_format'] = __('The SKU format may not contain {store}: SKUs are shared by every store.');
        }
        if ($data['instore_barcode_prefix'] === $data['scale_prefix']) {
            $errors['scale_prefix'] = __('The scale prefix must differ from the in-store barcode prefix.');
        }
        if ($data['scale_value_decimals'] > $data['scale_value_digits']) {
            $errors['scale_value_decimals'] = __('Value decimals cannot exceed the number of value digits.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Booleans are stored as "1"/"0" like the config defaults; everything else as entered.
        $booleans = ['update_prices_on_receive', 'allow_overselling', 'auto_batch_pick', 'block_expired_batches', 'blind_count_sheet', 'scale_enabled', 'update_check_enabled', 'registration_enabled'];
        foreach (array_keys(self::LOCATION_FIELDS) as $field) {
            $booleans[] = "location_{$field}_enabled";
        }

        $current = Settings::all();
        $changed = 0;
        foreach (array_keys(config('corestock.settings')) as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = in_array($key, $booleans, true) ? ($data[$key] ? '1' : '0') : (string) ($data[$key] ?? '');
            if ((string) ($current[$key] ?? '') !== $value) {
                Settings::set($key, $value); // audits old/new (FR-SET-01)
                $changed++;
            }
        }

        return $redirect->with('success', $changed ? ($changed === 1 ? __('Settings saved (:count change).', ['count' => $changed]) : __('Settings saved (:count changes).', ['count' => $changed])) : __('No changes to save.'));
    }

    /** "Check now" on the Updates tab. */
    public function checkUpdates()
    {
        $redirect = redirect()->route('settings.index', ['tab' => 'updates']);
        if (! UpdateCheck::enabled()) {
            return $redirect->with('error', __('The update check is turned off.'));
        }
        if (! UpdateCheck::run()) {
            return $redirect->with('error', __('Could not reach the update server: :error', ['error' => Settings::get('update_error')]));
        }
        $update = UpdateCheck::available();

        return $redirect->with('success', $update
            ? __('CoreStock24 :version is available.', ['version' => $update['version']])
            : __('CoreStock24 :version is up to date.', ['version' => UpdateCheck::version()]));
    }

    private function preview(string $format, Store $store): string
    {
        try {
            DocumentNumber::validateFormat($format);

            return DocumentNumber::render($format, $store, now(), 1);
        } catch (StockException $e) {
            return __('Invalid').': '.$e->getMessage();
        }
    }
}
