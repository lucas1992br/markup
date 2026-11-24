@props(['label' => 'Competência'])

{{-- Month/year picker; emits `Y-m`. Bind with wire:model.live (see WithReportFilters). --}}
<x-date month-year-only :label="$label" {{ $attributes }} />
