@props(['title', 'subtitle' => null])

{{-- Page title with optional subtitle and an actions slot (buttons aligned to the right). --}}
<div {{ $attributes->class('mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between') }}>
    <div class="min-w-0">
        <h1 class="truncate text-2xl font-semibold text-gray-900 dark:text-dark-50">{{ $title }}</h1>

        @if ($subtitle)
            <p class="mt-1 text-sm text-gray-500 dark:text-dark-300">{{ $subtitle }}</p>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
