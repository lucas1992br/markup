@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' - ' : '' }}{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @tallStackUiScript
        @tallStackUiStyle

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="min-h-screen bg-gray-50 font-sans text-gray-800 antialiased dark:bg-dark-900 dark:text-dark-100">
        <x-toast />
        <x-dialog />

        @auth
            <x-layout>
                <x-slot:header>
                    <x-layout.header>
                        <x-slot:right>
                            <div class="flex items-center gap-3">
                                <span class="hidden text-sm font-medium text-gray-700 sm:inline dark:text-dark-200" data-test="current-user-name">
                                    {{ auth()->user()->name }}
                                </span>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-button type="submit" icon="arrow-left-start-on-rectangle" color="secondary" flat sm text="Sair" />
                                </form>
                            </div>
                        </x-slot:right>
                    </x-layout.header>
                </x-slot:header>

                <x-slot:menu>
                    <x-side-bar thin-scroll>
                        <x-slot:brand>
                            <div class="mt-6 mb-2 flex items-center px-4">
                                <span class="text-lg font-bold text-primary-600 dark:text-white">{{ config('app.name') }}</span>
                            </div>
                        </x-slot:brand>

                        @foreach (\App\Support\Navigation::groups() as $group)
                            @if ($group['label'] !== null && \App\Support\Navigation::hasVisibleItems($group, auth()->user()))
                                <x-side-bar.separator :text="$group['label']" line />
                            @endif

                            @foreach ($group['items'] as $item)
                                @can($item['permission'])
                                    <x-side-bar.item
                                        :text="$item['label']"
                                        :icon="$item['icon']"
                                        :route="route($item['route'])"
                                        :current="request()->routeIs($item['active'])"
                                        :badge="\App\Support\Navigation::badgeFor($item['route'])"
                                        data-menu-item="{{ $item['route'] }}"
                                    />
                                @endcan
                            @endforeach
                        @endforeach
                    </x-side-bar>
                </x-slot:menu>

                {{ $slot }}
            </x-layout>
        @else
            {{ $slot }}
        @endauth

        @livewireScripts
    </body>
</html>
