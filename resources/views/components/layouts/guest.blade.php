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

        <main class="flex min-h-dvh flex-col items-center justify-center px-4 py-8 sm:px-6">
            <div class="w-full max-w-sm sm:max-w-md">
                <h1 class="mb-6 text-center text-2xl font-bold text-primary-600 dark:text-white">
                    {{ config('app.name') }}
                </h1>

                <x-card>
                    @if ($title)
                        <h2 class="mb-4 text-lg font-semibold text-gray-800 dark:text-dark-100">{{ $title }}</h2>
                    @endif

                    {{ $slot }}
                </x-card>
            </div>
        </main>

        @livewireScripts
    </body>
</html>
