@props(['label' => 'Marketplace / conta', 'includeInactive' => false])

{{-- Accounts grouped by marketplace, plus "Todas" and whole-marketplace entries (see AccountFilter). --}}
<x-select.styled
    :label="$label"
    :options="\App\Support\Filters\AccountFilter::options(onlyActive: ! $includeInactive)"
    select="label:label|value:value"
    grouped
    searchable
    {{ $attributes }}
/>
