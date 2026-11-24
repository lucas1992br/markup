@props(['message' => 'Nenhum registro encontrado.', 'icon' => 'inbox'])

{{-- Empty list placeholder: icon, message and an optional slot for a call to action. --}}
<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 px-4 py-12 text-center') }} role="status">
    <x-icon :icon="$icon" class="h-10 w-10 text-gray-400 dark:text-dark-400" />

    <p class="text-sm text-gray-500 dark:text-dark-300">{{ $message }}</p>

    @if ($slot->isNotEmpty())
        <div class="mt-2">
            {{ $slot }}
        </div>
    @endif
</div>
