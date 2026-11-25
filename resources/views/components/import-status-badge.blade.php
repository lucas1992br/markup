@props(['status'])

{{-- Import status (`App\Models\ImportStatus`) as a colored badge. --}}
<x-badge
    :text="$status->name"
    :color="$status->badgeColor()"
    light
    {{ $attributes->merge(['data-test' => 'import-status-'.$status->slug]) }}
/>
