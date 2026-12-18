@php
    $item = function (string $route, string $label, string $icon, array $activePatterns = []) {
        $patterns = $activePatterns ?: [explode('.', $route)[0].'.*'];
        $active = request()->routeIs(...$patterns);
        $classes = $active
            ? 'bg-primary-50 text-primary font-semibold'
            : 'text-slate-600 hover:bg-slate-50 hover:text-ink';
        return '<a href="'.route($route).'" class="flex items-center gap-3 rounded-lg px-3 py-2 '.$classes.'">'
            .view('components.icon', ['name' => $icon, 'class' => 'w-5 h-5 '.($active ? 'text-primary' : 'text-slate-400')])->render()
            .'<span>'.e($label).'</span></a>';
    };
@endphp

<div>
    {!! $item('dashboard', __('Dashboard'), 'home', ['dashboard']) !!}
</div>

@can('products.view')
<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Catalog') }}</div>
    {!! $item('products.index', __('Products'), 'cube') !!}
    @can('taxonomies.manage')
        {!! $item('categories.index', __('Categories'), 'tag') !!}
        {!! $item('brands.index', __('Brands'), 'bookmark') !!}
        {!! $item('units.index', __('Units of measure'), 'scale', ['units.*', 'unit-categories.*']) !!}
        {!! $item('tax-rules.index', __('Tax rules'), 'receipt-percent') !!}
    @endcan
    @can('labels.print')
        {!! $item('labels.index', __('Print labels'), 'printer') !!}
    @endcan
</div>

<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Stock') }}</div>
    {!! $item('available-stock.index', __('Available stock'), 'archive-box') !!}
    {!! $item('stock-activity.index', __('Stock activity'), 'list') !!}
    @can('products.adjust_stock')
        {!! $item('adjustments.index', __('Adjustments'), 'adjustments', ['adjustments.*', 'adjustment-reasons.*']) !!}
    @endcan
    @can('stock_takes.create')
        {!! $item('stock-takes.index', __('Stock takes'), 'clipboard-check') !!}
    @endcan
    {!! $item('transfers.index', __('Transfers'), 'truck') !!}
    {!! $item('batches.index', __('Batches & expiry'), 'beaker') !!}
    {!! $item('alerts.low-stock', __('Low stock'), 'bell-alert', ['alerts.low-stock*']) !!}
    {!! $item('alerts.oversold', __('Oversold items'), 'exclamation', ['alerts.oversold*']) !!}
</div>
@endcan

@if(auth()->user()->hasPermission('suppliers.view') || auth()->user()->hasPermission('purchases.view'))
<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Purchasing') }}</div>
    @can('suppliers.view') {!! $item('suppliers.index', __('Suppliers'), 'building-storefront') !!} @endcan
    @can('purchases.view')
        {!! $item('purchases.index', __('Purchases'), 'shopping-cart') !!}
        @can('purchase_returns.manage') {!! $item('purchase-returns.index', __('Purchase returns'), 'arrow-uturn-left') !!} @endcan
        {!! $item('supplier-payments.index', __('Supplier payments'), 'banknotes') !!}
    @endcan
</div>
@endif

@can('sales.view')
<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Sales') }}</div>
    {!! $item('sales.index', __('Sales'), 'receipt') !!}
    {!! $item('refunds.index', __('Refunds'), 'arrow-path', ['refunds.*', 'return-reasons.*']) !!}
</div>
@endcan

@if(auth()->user()->hasPermission('reports.view_inventory') || auth()->user()->hasPermission('reports.view_suppliers'))
<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Insights') }}</div>
    {!! $item('reports.index', __('Reports'), 'chart-bar') !!}
</div>
@endif

@if(auth()->user()->hasPermission('stores.manage') || auth()->user()->hasPermission('users.manage') || auth()->user()->hasPermission('settings.manage') || auth()->user()->hasPermission('audit.view'))
<div>
    <div class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Administration') }}</div>
    @can('stores.manage') {!! $item('stores.index', __('Stores'), 'building-office') !!} @endcan
    @can('users.manage')
        {!! $item('users.index', __('Users'), 'users') !!}
        {!! $item('roles.index', __('Roles & permissions'), 'shield') !!}
    @endcan
    @can('settings.manage')
        {!! $item('settings.index', __('Settings'), 'cog') !!}
        {!! $item('currencies.index', __('Currencies'), 'currency') !!}
    @endcan
    @can('audit.view') {!! $item('audit-log.index', __('Audit log'), 'document-text') !!} @endcan
</div>
@endif
