@props(['label' => 'Período'])

{{-- Date range picker; emits `[Y-m-d, Y-m-d]`. Bind with wire:model.live (see WithReportFilters). --}}
<x-date range format="DD/MM/YYYY" :label="$label" {{ $attributes }} />
