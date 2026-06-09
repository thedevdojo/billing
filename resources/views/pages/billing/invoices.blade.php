<?php

use function Laravel\Folio\{middleware, name};

middleware(['auth']);
name('billing.invoices');

?>

<x-billing.layout title="Invoices">
    @php($invoices = auth()->user()->invoices())

    <div class="max-w-2xl mx-auto">
        <h1 class="mb-6 text-2xl font-bold tracking-tight">Invoices</h1>

        @if(empty($invoices))
            <p class="text-sm text-gray-500">You don't have any invoices yet.</p>
        @else
            <div class="overflow-hidden bg-white border border-gray-200 rounded-xl">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-xs font-medium text-left text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-3 text-xs font-medium text-left text-gray-500 uppercase">Total</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($invoices as $invoice)
                            <tr>
                                <td class="px-4 py-3 text-sm text-gray-700">{{ $invoice->created }}</td>
                                <td class="px-4 py-3 text-sm text-gray-700">{{ $invoice->total }}</td>
                                <td class="px-4 py-3 text-sm text-right">
                                    <a href="{{ $invoice->download }}" class="font-medium text-gray-900 underline">Download</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-billing.layout>
