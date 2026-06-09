<?php

use function Laravel\Folio\{middleware, name};

middleware(['auth']);
name('billing.checkout');

?>

<x-billing.layout title="Checkout">
    <div class="max-w-2xl mx-auto mb-8 text-center">
        <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ config('devdojo.billing.language.subscriptions.header') }}</h1>
        <p class="mt-2 text-sm text-gray-500">{{ config('devdojo.billing.language.subscriptions.description') }}</p>
    </div>

    @if($notification = config('devdojo.billing.language.subscriptions.notification'))
        <div class="max-w-2xl mx-auto mb-6 px-4 py-3 text-sm text-center text-gray-700 bg-gray-100 rounded-lg">
            {{ $notification }}
        </div>
    @endif

    <livewire:billing.checkout />
</x-billing.layout>
