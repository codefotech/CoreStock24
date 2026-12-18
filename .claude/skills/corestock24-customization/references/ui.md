# UI guide

Blade, Tailwind (CDN) and Alpine.js. There is no build step: edit the file and refresh.

## Page skeleton

```blade
@extends('layouts.app')
@section('title', __('Deliveries'))

@section('content')
<x-page-header :title="__('Deliveries')" :subtitle="__('Goods sent to customers.')">
    <a href="{{ route('deliveries.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New delivery') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar><div class="w-72"><input type="search" name="q" value="{{ request('q') }}" class="form-input"></div></x-filter-bar>
    </div>
    @if($deliveries->isEmpty())
        <x-empty-state :title="__('No deliveries yet')" :message="__('Create the first one.')" icon="truck"/>
    @else
        <div class="overflow-x-auto"><table class="table-list">…</table></div>
        {{ $deliveries->links() }}
    @endif
</x-card>
@endsection
```

Page scripts go in `@push('scripts')`.

## Components (`resources/views/components`)

| Component | Use |
| --- | --- |
| `x-input` | `name label value type required help placeholder step min` |
| `x-select` | `name label :options="[value => label]" value placeholder required help` |
| `x-textarea`, `x-checkbox` | `name label value rows` / `name label :checked help` (a hidden 0 is sent when unticked) |
| `x-card` | `title`, `:padding="false"` for tables, `<x-slot:actions>` |
| `x-kpi` | `label value hint icon tone href` |
| `x-badge` | `tone`: slate, primary, success, warning, danger, info, violet |
| `x-status-badge` | `:status="$doc->status"` |
| `x-confirm-button` | `:action method="DELETE" :confirm` |
| `x-modal` | `name title width`; open with `$dispatch('open-modal', 'name')` |
| `x-product-picker` | `:store`; sends a `product-picked` window event with the product's details |
| `x-icon` | `name class` |

Form components restore old input and show validation errors by themselves. Errors on line rows (`lines.0.qty`) appear
only in the summary at the top, so name the product or row in the message. Buttons: `btn` with `btn-primary`,
`btn-secondary`, `btn-danger`, `btn-ghost`, `btn-sm`. Numeric table cells use `class="num"`.

Line-item forms (add products, quantities, totals) follow `resources/views/stock/adjustments/form.blade.php`: an Alpine
`lines` array, `<x-product-picker>` and hidden inputs named `lines[0][qty]`. Totals in the browser are for display; the
server calculates them again.

## Mistakes to avoid

- **Apostrophes in component attributes**: write `:label="__('Supplier\'s code')"`. A double quote inside ends the attribute.
- **Right-to-left**: use `ms- me- ps- pe- start- end- text-start text-end`, not `ml- mr- pl- pr- left- right-`.
- **PHP values in JavaScript**: use `@js($value)`, never `'{{ $value }}'`.
- **Letter-spacing on Bengali or Arabic** breaks the joined letters.
- **Phones**: wrap tables in `overflow-x-auto` and start grids with one column (`grid md:grid-cols-2`).
