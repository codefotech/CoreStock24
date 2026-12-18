<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Labels') }} · {{ $total }} · {{ $company }}</title>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    @php
        $w = $size['width'];
        $h = $size['height'];
        $small = $h < 25;
        $barHeight = max(18, min(70, (int) round($h * 1.3)));
    @endphp
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: Arial, Helvetica, sans-serif; color: #000; }
        .toolbar { position: sticky; top: 0; z-index: 10; background: #0A2540; color: #fff; padding: 10px 16px; display: flex; align-items: center; gap: 12px; font-size: 14px; }
        .toolbar button { background: #0066E0; color: #fff; border: 0; border-radius: 6px; padding: 8px 14px; font-weight: 600; cursor: pointer; }
        .toolbar a { color: #cbd5e1; text-decoration: none; }
        .pages { padding: 16px; display: flex; flex-direction: column; align-items: center; gap: 16px; }
        .page {
            background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.2);
            @if($layout === 'sheet')
            width: 210mm; height: 297mm;
            display: grid; grid-template-columns: repeat({{ $size['cols'] }}, {{ $w }}mm); grid-auto-rows: {{ $h }}mm; align-content: start;
            @else
            width: {{ $w }}mm; height: {{ $h }}mm;
            @endif
            overflow: hidden; page-break-after: always; break-after: page;
        }
        .page:last-child { page-break-after: auto; break-after: auto; }
        .label {
            width: {{ $w }}mm; height: {{ $h }}mm; padding: {{ $small ? '1mm' : '2mm' }}; overflow: hidden;
            display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 0.5mm;
        }
        .label .name { font-size: {{ $small ? '7pt' : ($h < 35 ? '8pt' : '10pt') }}; font-weight: 700; line-height: 1.1; max-height: 2.3em; overflow: hidden; width: 100%; }
        .label .sku { font-size: {{ $small ? '6pt' : '7.5pt' }}; color: #333; font-family: "Courier New", monospace; }
        .label .price { font-size: {{ $small ? '9pt' : ($h < 35 ? '11pt' : '14pt') }}; font-weight: 800; line-height: 1; }
        .label .loc { font-size: {{ $small ? '6pt' : '7.5pt' }}; color: #333; }
        .label svg { max-width: 100%; height: auto; display: block; }
        @page {
            @if($layout === 'sheet') size: A4; @else size: {{ $w }}mm {{ $h }}mm; @endif
            margin: 0;
        }
        @media print {
            html, body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .pages { padding: 0; gap: 0; display: block; }
            .page { box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">{{ __('Print') }}</button>
        <span>{{ trans_choice(':count label|:count labels', $total, ['count' => $total]) }} · {{ $layout === 'sheet' ? __('A4 sheet, :cols × :rows', ['cols' => $size['cols'], 'rows' => $size['rows']]) : __('roll :width × :height mm', ['width' => $w, 'height' => $h]) }} · {{ trans_choice(':count page|:count pages', count($pages), ['count' => count($pages)]) }}</span>
        <a href="{{ route('labels.index') }}" style="margin-left:auto">{{ __('← Back to label setup') }}</a>

    </div>

    <div class="pages">
        @foreach($pages as $page)
            <div class="page">
                @foreach($page as $label)
                    <div class="label">
                        @if(in_array('name', $fields))<div class="name">{{ $label['name'] }}</div>@endif
                        @if(in_array('sku', $fields))<div class="sku">{{ $label['sku'] }}</div>@endif
                        @if(in_array('price', $fields))<div class="price">{{ money($label['price']) }}</div>@endif
                        @if(in_array('barcode', $fields) && $label['barcode'] !== '')
                            <svg class="barcode"
                                 jsbarcode-format="{{ $label['format'] }}"
                                 jsbarcode-value="{{ $label['barcode'] }}"
                                 jsbarcode-height="{{ $barHeight }}"
                                 jsbarcode-width="{{ $small ? 1 : ($w < 45 ? 1 : 1.5) }}"
                                 jsbarcode-fontsize="{{ $small ? 9 : 11 }}"
                                 jsbarcode-margin="0"
                                 jsbarcode-textmargin="1"
                                 jsbarcode-displayvalue="true"></svg>
                        @endif
                        @if(in_array('location', $fields) && $label['location'] !== '')<div class="loc">{{ $label['location'] }}</div>@endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof JsBarcode === 'undefined') return;
            document.querySelectorAll('svg.barcode').forEach(function (el) {
                var format = el.getAttribute('jsbarcode-format');
                var value = el.getAttribute('jsbarcode-value');
                var opts = {
                    format: format,
                    height: parseInt(el.getAttribute('jsbarcode-height'), 10),
                    width: parseFloat(el.getAttribute('jsbarcode-width')),
                    fontSize: parseInt(el.getAttribute('jsbarcode-fontsize'), 10),
                    margin: 0, textMargin: 1, displayValue: true,
                    valid: function (ok) { if (! ok) { try { JsBarcode(el, value, Object.assign({}, opts, { format: 'CODE128' })); } catch (e) {} } }
                };
                try { JsBarcode(el, value, opts); } catch (e) {
                    try { JsBarcode(el, value, Object.assign({}, opts, { format: 'CODE128' })); } catch (e2) {}
                }
            });
        });
    </script>
</body>
</html>
