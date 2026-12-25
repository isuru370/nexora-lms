@php
    $status = $session->status();
    [$color, $label] = match ($status) {
        \App\Models\LiveSession::ONGOING => ['red', __('Live now')],
        \App\Models\LiveSession::COMPLETED => ['green', __('Completed')],
        \App\Models\LiveSession::CANCELLED => ['slate', __('Cancelled')],
        default => ['blue', __('Scheduled')],
    };
@endphp
<x-ui.badge :color="$color">{{ $label }}</x-ui.badge>
