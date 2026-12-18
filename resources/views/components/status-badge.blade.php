@props(['status'])
@php
    $map = [
        'draft' => ['slate', __('Draft')],
        'requested' => ['violet', __('Requested')],
        'submitted' => ['info', __('Submitted')],
        'posted' => ['success', __('Posted')],
        'in_transit' => ['warning', __('In transit')],
        'received' => ['success', __('Received')],
        'partially_received' => ['warning', __('Partially received')],
        'partially_paid' => ['warning', __('Partially paid')],
        'paid' => ['success', __('Paid')],
        'cancelled' => ['danger', __('Cancelled')],
        'completed' => ['success', __('Completed')],
        'voided' => ['danger', __('Voided')],
        'active' => ['success', __('Active')],
        'inactive' => ['slate', __('Inactive')],
        'live' => ['success', __('Live')],
        'expiring_soon' => ['warning', __('Expiring soon')],
        'expired' => ['danger', __('Expired')],
        'archived' => ['slate', __('Archived')],
        'overdue' => ['danger', __('Overdue')],
    ];
    [$tone, $label] = $map[$status] ?? ['slate', ucfirst(str_replace('_', ' ', (string) $status))];
@endphp
<x-badge :tone="$tone" dot {{ $attributes }}>{{ $label }}</x-badge>
