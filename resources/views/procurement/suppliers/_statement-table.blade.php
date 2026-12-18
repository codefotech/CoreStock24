{{-- Statement of account rows (FR-SUP-02). Expects $statement, $from, $to. --}}
<div class="overflow-x-auto">
    <table class="table-list">
        <thead><tr>
            <th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Number') }}</th><th>{{ __('Description') }}</th>
            <th class="num">{{ __('Credit (purchases)') }}</th><th class="num">{{ __('Debit (payments / returns)') }}</th><th class="num">{{ __('Balance') }}</th>
        </tr></thead>
        <tbody>
            <tr class="bg-slate-50">
                <td class="whitespace-nowrap">{{ $from->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                <td colspan="5" class="font-semibold">{{ __('Opening balance') }}</td>
                <td class="num font-semibold">@money($statement['opening'])</td>
            </tr>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td class="whitespace-nowrap">{{ $row['date']->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td>
                        @if($row['type'] === 'Purchase')<x-badge tone="info">{{ __('Purchase') }}</x-badge>
                        @elseif($row['type'] === 'Return')<x-badge tone="violet">{{ __('Return') }}</x-badge>
                        @else<x-badge tone="success">{{ __('Payment') }}</x-badge>@endif
                    </td>
                    <td><a href="{{ $row['url'] }}" class="font-mono text-xs text-primary hover:underline">{{ $row['number'] }}</a></td>
                    <td class="text-muted">{{ $row['description'] }}</td>
                    <td class="num">{{ $row['credit'] > 0 ? money($row['credit']) : '' }}</td>
                    <td class="num">{{ $row['debit'] > 0 ? money($row['debit']) : '' }}</td>
                    <td class="num">@money($row['balance'])</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-8">{{ __('No transactions in this period.') }}</td></tr>
            @endforelse
            <tr class="bg-slate-50">
                <td class="whitespace-nowrap">{{ $to->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                <td colspan="3" class="font-semibold">{{ __('Closing balance') }}</td>
                <td class="num font-semibold">@money($statement['credits'])</td>
                <td class="num font-semibold">@money($statement['debits'])</td>
                <td class="num font-bold {{ $statement['closing'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">@money($statement['closing'])</td>
            </tr>
        </tbody>
    </table>
</div>
<p class="px-5 py-3 text-xs text-muted">{{ __('A positive balance is owed to the supplier; a negative balance is supplier credit in your favour.') }}</p>
