@props(['status', 'label' => null])

@php
    $map = [
        'active' => 'success',
        'available' => 'success',
        'approved' => 'success',
        'paid' => 'success',
        'confirmed' => 'success',
        'published' => 'success',
        'pending' => 'warning',
        'expiring_soon' => 'warning',
        'suspended' => 'danger',
        'inactive' => 'warning',
        'draft' => 'warning',
        'maintenance' => 'warning',
        'expired' => 'danger',
        'rejected' => 'danger',
        'revoked' => 'danger',
        'cancelled' => 'danger',
        'archived' => 'danger',
        'assigned' => 'info',
        'renewed' => 'info',
        'scheduled' => 'info',
        'live' => 'danger',
        'completed' => 'success',
    ];

    $appearance = $map[strtolower((string) $status)] ?? 'neutral';
@endphp

<x-mbui.badge :appearance="$appearance">{{ $label ?? ucwords(str_replace('_', ' ', $status)) }}</x-mbui.badge>
