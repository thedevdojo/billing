@props([
    'title' => 'Billing',
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    @livewireStyles
</head>
<body class="min-h-screen text-gray-900 antialiased">
    <div class="max-w-5xl px-4 py-10 mx-auto sm:px-6 lg:px-8">
        {{-- Branded logo --}}
        <div class="flex items-center justify-center mb-10">
            @php($logo = config('devdojo.billing.style.logo'))
            @if($logo)
                <img src="{{ $logo }}" style="height: {{ config('devdojo.billing.style.logo_height', 36) }}px" alt="{{ config('app.name') }}">
            @else
                <span class="text-xl font-bold tracking-tight">{{ config('app.name') }}</span>
            @endif
        </div>

        {{ $slot }}
    </div>

    {{-- Lightweight "saved" toast used by the setup components --}}
    <div x-data="{ show: false }"
         x-on:saved-message-open.window="show = true; setTimeout(() => show = false, 2000)"
         x-cloak
         x-show="show"
         class="fixed bottom-5 right-5 px-4 py-2 text-sm font-medium text-white bg-gray-900 rounded-lg shadow-lg">
        Saved
    </div>
    <script>
        window.savedMessageOpen = function () {
            window.dispatchEvent(new CustomEvent('saved-message-open'));
        }
    </script>

    @livewireScripts
</body>
</html>
