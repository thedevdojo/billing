<?php

use function Laravel\Folio\{middleware, name};

middleware(['view-billing-setup']);
name('billing.setup');

?>

<x-billing.layout title="Billing Setup">
    <div x-data="{ tab: 'appearance' }" class="max-w-2xl mx-auto">
        <div class="mb-8 text-center">
            <h1 class="text-2xl font-bold tracking-tight">Billing Setup</h1>
            <p class="mt-1 text-sm text-gray-500">Configure your checkout appearance, copy, and payment keys.</p>
        </div>

        <div class="flex justify-center gap-1 p-1 mb-8 bg-gray-100 rounded-lg">
            <button @click="tab = 'appearance'" :class="tab === 'appearance' ? 'bg-white shadow-sm' : 'text-gray-500'" class="px-4 py-1.5 text-sm font-medium rounded-md">Appearance</button>
            <button @click="tab = 'language'" :class="tab === 'language' ? 'bg-white shadow-sm' : 'text-gray-500'" class="px-4 py-1.5 text-sm font-medium rounded-md">Language</button>
            <button @click="tab = 'keys'" :class="tab === 'keys' ? 'bg-white shadow-sm' : 'text-gray-500'" class="px-4 py-1.5 text-sm font-medium rounded-md">Payment Keys</button>
        </div>

        <div class="p-6 bg-white border border-gray-200 rounded-xl">
            <div x-show="tab === 'appearance'"><livewire:billing.setup.appearance /></div>
            <div x-show="tab === 'language'" x-cloak><livewire:billing.setup.language /></div>
            <div x-show="tab === 'keys'" x-cloak><livewire:billing.setup.keys /></div>
        </div>

        <p class="mt-6 text-xs text-center text-gray-400">
            This page is visible in your local environment, or to users granted the <code>viewBillingSetup</code> ability.
        </p>
    </div>
</x-billing.layout>
