@props([
    'title' => 'Billing',
])

{{--
    The generic billing shell — a quiet, focused checkout surface. Apps with
    their own design system shadow this component (an app-level
    resources/views/components/billing/layout.blade.php wins) to put the
    billing pages in their own chrome.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[#fafafa] antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>[x-cloak] { display: none !important; }</style>
    @livewireStyles
</head>
<body class="min-h-full text-gray-950">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="mb-10 flex items-center justify-center">
            @php($logo = config('devdojo.billing.style.logo'))
            @if($logo)
                <a href="{{ url('/') }}"><img src="{{ $logo }}" style="height: {{ config('devdojo.billing.style.logo_height', 36) }}px" alt="{{ config('app.name') }}"></a>
            @else
                <a href="{{ url('/') }}" class="text-xl font-bold tracking-tight">{{ config('app.name') }}</a>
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
