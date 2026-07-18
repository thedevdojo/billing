<?php

use function Laravel\Folio\{middleware, name};

middleware(['auth']);
name('billing.invoices');

?>

<x-billing.layout title="Invoices">
    @php($invoices = collect(auth()->user()->invoices() ?? []))

    <div class="mx-auto w-full max-w-2xl">
        <h1 class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">Invoices</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-neutral-400">Every receipt for this account, ready to download.</p>

        @if($invoices->isEmpty())
            <div class="mt-6 flex flex-col items-center rounded-2xl border border-dashed border-gray-950/15 px-6 py-12 text-center dark:border-white/15">
                <svg class="size-6 text-gray-300 dark:text-neutral-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/></svg>
                <p class="mt-3 text-sm font-medium text-gray-500 dark:text-neutral-400">No invoices yet</p>
                <p class="mt-1 text-xs text-gray-400 dark:text-neutral-500">Your first invoice will appear here after your first payment.</p>
            </div>
        @else
            <div class="mt-6 overflow-hidden rounded-2xl bg-white ring-1 ring-gray-950/10 dark:bg-neutral-900 dark:ring-white/10">
                <ul class="divide-y divide-gray-950/[0.06] dark:divide-white/[0.06]">
                    @foreach($invoices as $invoice)
                        <li class="flex items-center justify-between gap-4 px-5 py-4">
                            <div class="flex min-w-0 items-center gap-3.5">
                                <span class="flex size-9 flex-none items-center justify-center rounded-lg bg-gray-950/[0.04] text-gray-500 dark:bg-white/10 dark:text-neutral-300">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $invoice->number ?? $invoice->id }}</p>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-neutral-400">{{ $invoice->created }}</p>
                                </div>
                            </div>
                            <div class="flex flex-none items-center gap-4">
                                @if(($invoice->status ?? null) && $invoice->status !== 'paid')
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-700">{{ str($invoice->status)->headline() }}</span>
                                @endif
                                <span class="text-sm font-semibold tabular-nums text-gray-950 dark:text-white">${{ $invoice->total }}</span>
                                <a href="{{ $invoice->download }}" target="_blank" rel="noopener"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-gray-950/15 px-3 text-xs font-semibold text-gray-950 transition hover:bg-gray-50 dark:border-white/15 dark:text-white dark:hover:bg-white/5">
                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                                    PDF
                                </a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-billing.layout>
