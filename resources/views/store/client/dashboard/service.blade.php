<li>
    <a class="nd-row" href="{{ $url }}">
        <span class="nd-row-icon">@include('store.client.dashboard.icon', ['icon' => $icon])</span>
        <span class="nd-row-copy">
            <strong>{{ $name }}</strong>
            <small>{{ $type }}@if($detail) · {{ $detail }}@endif</small>
        </span>
        <span @class([
            'nd-badge',
            'nd-badge-good' => $status === 'active',
            'nd-badge-warn' => in_array($status, ['awaiting_payment', 'provisioning', 'installing', 'restoring_backup'], true),
            'nd-badge-bad' => in_array($status, ['suspended', 'provisioning_failed', 'install_failed', 'reinstall_failed'], true),
        ])>{{ $serviceStatuses[$status] ?? ucfirst(str_replace('_', ' ', $status)) }}</span>
    </a>
</li>
