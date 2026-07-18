@props([
    // Best yearly discount across plans, as an integer percentage — the
    // checkout passes it so the Yearly segment can sell itself.
    'savings' => null,
])

<div x-show="billing_cycle_available == 'both'" x-cloak class="mb-8">
    <div class="inline-grid h-10 grid-cols-2 items-center gap-1 rounded-full bg-gray-950/[0.05] p-1 dark:bg-white/10" role="tablist" aria-label="Billing cycle">
        <button type="button" @click="billing_cycle_selected = 'month'"
            :class="billing_cycle_selected == 'month' ? 'bg-white text-gray-950 shadow-sm dark:bg-neutral-800 dark:text-white' : 'text-gray-500 hover:text-gray-800 dark:text-neutral-400 dark:hover:text-neutral-200'"
            :aria-selected="billing_cycle_selected == 'month'"
            class="inline-flex h-8 cursor-pointer items-center justify-center rounded-full px-4 text-[13px] font-semibold transition-all duration-200 whitespace-nowrap">
            Monthly
        </button>
        <button type="button" @click="billing_cycle_selected = 'year'"
            :class="billing_cycle_selected == 'year' ? 'bg-white text-gray-950 shadow-sm dark:bg-neutral-800 dark:text-white' : 'text-gray-500 hover:text-gray-800 dark:text-neutral-400 dark:hover:text-neutral-200'"
            :aria-selected="billing_cycle_selected == 'year'"
            class="inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded-full px-4 text-[13px] font-semibold transition-all duration-200 whitespace-nowrap">
            Yearly
            @if($savings)
                <span class="rounded-full bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">−{{ $savings }}%</span>
            @endif
        </button>
    </div>
</div>
