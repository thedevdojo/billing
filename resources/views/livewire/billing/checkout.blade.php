<section>
    @php
        // The plan collection drives everything: cards, the cycle toggle, and
        // the highlight. "Paid" keys off the display prices — a priced plan
        // whose Stripe price IDs aren't pasted in yet still renders as a paid
        // tier (its button explains checkout isn't wired up when clicked).
        $paidPlans = $plans->filter(fn ($p) => filled($p->monthly_price_id) || filled($p->yearly_price_id)
            || (is_numeric($p->monthly_price) && $p->monthly_price > 0)
            || (is_numeric($p->yearly_price) && $p->yearly_price > 0));
        // The plan named by settings.highlight_plan, when a paid plan carries
        // that name; otherwise 3+ paid tiers highlight the middle one (the
        // classic "most popular" slot — rounding up on even counts, matching
        // the marketing pricing page) and 1–2 tiers the top tier.
        $sortedPaid = $paidPlans->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
        $highlightId = $sortedPaid->firstWhere('name', config('devdojo.billing.settings.highlight_plan'))?->id
            ?? ($sortedPaid->count() >= 3
                ? $sortedPaid->get(intdiv($sortedPaid->count(), 2))?->id
                : $sortedPaid->last()?->id);

        // The yearly-savings chip: best discount across paid plans.
        $savings = $paidPlans
            ->filter(fn ($p) => is_numeric($p->monthly_price) && is_numeric($p->yearly_price) && $p->monthly_price > 0 && $p->yearly_price > 0)
            ->map(fn ($p) => (int) round((1 - ($p->yearly_price / ($p->monthly_price * 12))) * 100))
            ->filter(fn ($pct) => $pct > 0)
            ->max();

        $isSubscriber = auth()->check() && method_exists(auth()->user(), 'subscriber') && auth()->user()->subscriber();

        // The free tier renders as a full-width banner above the paid ladder
        // (mirroring the marketing pricing page), so the grid only holds paid
        // plans. Prefer the default plan; fall back to the first unpaid one.
        $bannerPlan = $plans->first(fn ($p) => ! $paidPlans->contains('id', $p->id) && $p->default)
            ?? $plans->first(fn ($p) => ! $paidPlans->contains('id', $p->id));
        $gridPlans = $bannerPlan ? $plans->reject(fn ($p) => $p->id === $bannerPlan->id)->values() : $plans;
        $columns = min(max($gridPlans->count(), 1), 4);

        // "Current" for the banner follows the same rule as the cards: the
        // subscribed plan, or the default plan for anyone never subscribed.
        $bannerIsCurrent = $bannerPlan && ($isSubscriber
            ? ($userPlan && $userPlan->id === $bannerPlan->id)
            : (bool) $bannerPlan->default);
    @endphp

    <div x-data="{
            billing_cycle_available: @entangle('billing_cycle_available'),
            billing_cycle_selected: @entangle('billing_cycle_selected'),
            fullScreenLoader: false,
            fullScreenLoaderMessage: 'Loading'
        }"
        @loader-show.window="fullScreenLoader = true"
        @loader-hide.window="fullScreenLoader = false"
        @loader-message.window="fullScreenLoaderMessage = event.detail.message"
        class="flex w-full flex-col items-center">

        <x-billing.billing_cycle_toggle :savings="$savings" />

        @if($plans->isEmpty())
            <div class="w-full max-w-sm rounded-2xl bg-white p-8 text-center ring-1 ring-gray-950/10 dark:bg-neutral-900 dark:ring-white/10">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">No plans are available right now</p>
                <p class="mt-1 text-[13px] leading-relaxed text-gray-500 dark:text-neutral-400">Please check back soon.</p>
            </div>
        @endif

        @if($bannerPlan)
            @php
                $bannerFeatures = is_array($bannerPlan->features)
                    ? $bannerPlan->features
                    : array_values(array_filter(array_map('trim', explode(',', (string) $bannerPlan->features))));
            @endphp
            {{-- Free — the full-width banner above the paid ladder --}}
            <div @class([
                'mb-5 flex w-full flex-col gap-6 rounded-2xl bg-white p-6 transition duration-200 dark:bg-neutral-900 lg:flex-row lg:items-center lg:gap-10',
                'max-w-sm' => $columns === 1,
                'max-w-3xl' => $columns === 2,
                'max-w-5xl' => $columns === 3,
                'max-w-6xl' => $columns === 4,
                'ring-2 ring-gray-950 dark:ring-white' => $bannerIsCurrent,
                'ring-1 ring-gray-950/10 dark:ring-white/10' => ! $bannerIsCurrent,
            ]) dusk="free-plan-banner">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">{{ $bannerPlan->name }}</h2>
                        <span class="text-3xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $bannerPlan->currency ?? '$' }}{{ $bannerPlan->monthly_price ?: '0' }}</span>
                        <span class="text-xs text-gray-500 dark:text-neutral-400">free forever — no credit card required</span>
                    </div>
                    @if($bannerPlan->description)
                        <p class="mt-2 text-[13px] leading-relaxed text-gray-500 dark:text-neutral-400">{{ $bannerPlan->description }}</p>
                    @endif
                    @if(count($bannerFeatures))
                        <ul class="mt-4 grid gap-x-8 gap-y-2.5 sm:grid-cols-2">
                            @foreach($bannerFeatures as $feature)
                                <li class="flex items-start gap-2.5 text-[13px] text-gray-700 dark:text-neutral-300">
                                    <svg class="mt-0.5 size-4 flex-none text-gray-950 dark:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="flex-none lg:self-center">
                    @if($bannerIsCurrent)
                        <span class="inline-flex items-center gap-2 rounded-full bg-gray-950 px-4 py-2 text-sm font-semibold text-white dark:bg-white dark:text-gray-950" dusk="current-plan-indicator">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                            You are on this plan
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full border border-gray-950/10 px-4 py-2 text-sm font-semibold text-gray-400 dark:border-white/10 dark:text-neutral-500">
                            Included with every account
                        </span>
                    @endif
                </div>
            </div>
        @endif

        <div @class([
            'grid w-full gap-5',
            'max-w-sm' => $columns === 1,
            'max-w-3xl sm:grid-cols-2' => $columns === 2,
            'max-w-5xl sm:grid-cols-2 lg:grid-cols-3' => $columns === 3,
            'max-w-6xl sm:grid-cols-2 lg:grid-cols-4' => $columns === 4,
        ])>
            @foreach($gridPlans as $plan)
                @php
                    $features = is_array($plan->features)
                        ? $plan->features
                        : array_values(array_filter(array_map('trim', explode(',', (string) $plan->features))));

                    $isPaid = $paidPlans->contains('id', $plan->id);
                    $hasPriceIds = filled($plan->monthly_price_id) || filled($plan->yearly_price_id);
                    $isHighlight = $plan->id === $highlightId;
                    // "Current" = the subscribed plan, or the default plan for
                    // everyone who has never subscribed.
                    $isCurrent = $isSubscriber
                        ? ($userPlan && $userPlan->id === $plan->id)
                        : (bool) $plan->default;
                @endphp
                <div
                    {{-- A plan missing its price for the selected cycle hides rather than showing a dead card. --}}
                    x-show="!{{ $hasPriceIds ? 'true' : 'false' }} || (billing_cycle_selected == 'month' && '{{ $plan->monthly_price_id }}' != '') || (billing_cycle_selected == 'year' && '{{ $plan->yearly_price_id }}' != '')"
                    @class([
                        'relative flex flex-col rounded-2xl bg-white p-6 transition duration-200 dark:bg-neutral-900',
                        'ring-2 ring-gray-950 shadow-[0_16px_40px_rgba(0,0,0,0.08)] dark:ring-white' => $isHighlight,
                        'ring-1 ring-gray-950/10 hover:ring-gray-950/20 dark:ring-white/10 dark:hover:ring-white/20' => ! $isHighlight,
                    ])>

                    @if($isHighlight)
                        <span class="absolute -top-3 left-6 inline-flex items-center rounded-full bg-gray-950 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.12em] text-white dark:bg-white dark:text-gray-950">
                            Most popular
                        </span>
                    @endif

                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $plan->name }}</h2>
                        @if($isCurrent)
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-600 dark:bg-white/10 dark:text-neutral-300">Current plan</span>
                        @endif
                    </div>

                    <div class="mt-4 flex items-baseline gap-1">
                        @if($isPaid)
                            <span class="text-4xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $plan->currency ?? '$' }}<span x-text="billing_cycle_selected == 'month' ? '{{ $plan->monthly_price }}' : '{{ $plan->yearly_price }}'"></span></span>
                            <span class="text-sm font-medium text-gray-500 dark:text-neutral-400" x-text="billing_cycle_selected == 'month' ? '/month' : '/year'"></span>
                        @else
                            <span class="text-4xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $plan->currency ?? '$' }}{{ $plan->monthly_price ?: '0' }}</span>
                            <span class="text-sm font-medium text-gray-500 dark:text-neutral-400">/month</span>
                        @endif
                    </div>

                    @if($plan->description)
                        <p class="mt-2 text-[13px] leading-relaxed text-gray-500 dark:text-neutral-400">{{ $plan->description }}</p>
                    @endif

                    @if(count($features))
                        <ul class="mt-5 space-y-2.5 border-t border-gray-950/[0.06] pt-5 dark:border-white/10">
                            @foreach($features as $feature)
                                <li class="flex items-start gap-2.5 text-[13px] text-gray-700 dark:text-neutral-300">
                                    <svg class="mt-0.5 size-4 flex-none text-gray-950 dark:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="mt-6 flex flex-1 flex-col justify-end">
                        @if($isCurrent && $isSubscriber && config('devdojo.billing.settings.billing_provider') == 'stripe' && $userSubscription?->cycle)
                            {{-- The same plan on the other cycle is still a switch. --}}
                            <span x-show="billing_cycle_selected == '{{ $userSubscription->cycle }}'" class="inline-flex h-10 w-full cursor-default items-center justify-center rounded-lg border border-gray-950/10 text-sm font-semibold text-gray-400 dark:border-white/10 dark:text-neutral-500">
                                You're on {{ $plan->name }}
                            </span>
                            <a x-show="billing_cycle_selected != '{{ $userSubscription->cycle }}'" x-cloak
                                x-bind:href="'{{ route('stripe.portal', ['plan' => $plan->id]) }}&cycle=' + billing_cycle_selected"
                                class="inline-flex h-10 w-full items-center justify-center rounded-lg border border-gray-950/15 text-sm font-semibold text-gray-950 transition hover:bg-gray-50 dark:border-white/15 dark:text-white dark:hover:bg-white/5">
                                Switch to <span class="ml-1" x-text="billing_cycle_selected == 'year' ? 'yearly' : 'monthly'"></span>
                            </a>
                        @elseif($isCurrent)
                            <span class="inline-flex h-10 w-full cursor-default items-center justify-center rounded-lg border border-gray-950/10 text-sm font-semibold text-gray-400 dark:border-white/10 dark:text-neutral-500">
                                You're on {{ $plan->name }}
                            </span>
                        @elseif(! $isPaid)
                            <span class="inline-flex h-10 w-full cursor-default items-center justify-center rounded-lg border border-gray-950/10 text-sm font-semibold text-gray-400 dark:border-white/10 dark:text-neutral-500">
                                Included with every account
                            </span>
                        @elseif(config('devdojo.billing.settings.billing_provider') == 'stripe')
                            @if($isSubscriber)
                                {{-- Plan changes confirm (and prorate) in the portal — never a second checkout. --}}
                                <a x-bind:href="'{{ route('stripe.portal', ['plan' => $plan->id]) }}&cycle=' + billing_cycle_selected"
                                    class="inline-flex h-10 w-full items-center justify-center rounded-lg border border-gray-950/15 text-sm font-semibold text-gray-950 transition hover:bg-gray-50 dark:border-white/15 dark:text-white dark:hover:bg-white/5">
                                    Switch to {{ $plan->name }}
                                </a>
                            @else
                                <button wire:click="redirectToStripeCheckout('{{ $plan->id }}')" wire:loading.attr="disabled" type="button"
                                    @class([
                                        'group inline-flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-lg text-sm font-semibold transition duration-200 active:scale-[0.99] disabled:opacity-60',
                                        'bg-gray-950 text-white hover:bg-gray-800 dark:bg-white dark:text-gray-950 dark:hover:bg-neutral-200' => $isHighlight,
                                        'border border-gray-950/15 text-gray-950 hover:bg-gray-50 dark:border-white/15 dark:text-white dark:hover:bg-white/5' => ! $isHighlight,
                                    ])>
                                    <span wire:loading.remove wire:target="redirectToStripeCheckout">Upgrade to {{ $plan->name }}</span>
                                    <span wire:loading wire:target="redirectToStripeCheckout">Opening secure checkout…</span>
                                    <svg wire:loading.remove wire:target="redirectToStripeCheckout" class="size-3.5 transition-transform duration-200 group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </button>
                            @endif
                        @else
                            @if($change)
                                {{-- Suffix the ids with the plan — this block repeats per plan card, and duplicate ids break the close-modal dispatch. --}}
                                <x-filament::modal width="lg" id="change-plan-modal-{{ $plan->id }}">
                                    <x-slot name="trigger">
                                        @if($userPlan && $plan->id == $userPlan->id)
                                            <x-billing.button rounded="md" color="{{ config('devdojo.billing.style.color') }}" x-show="billing_cycle_selected == '{{ $userSubscription->cycle }}'">You are currently on this plan</x-billing.button>
                                            <x-billing.button rounded="md" color="{{ config('devdojo.billing.style.color') }}" x-show="billing_cycle_selected != '{{ $userSubscription->cycle }}'">Switch to this plan</x-billing.button>
                                        @else
                                            <x-billing.button rounded="md" color="{{ config('devdojo.billing.style.color') }}">Switch to this plan</x-billing.button>
                                        @endif
                                    </x-slot>
                                    <div x-data class="relative flex flex-col items-center justify-center">
                                        <div
                                            @if($userPlan && $plan->id == $userPlan->id)
                                                x-show="billing_cycle_selected != '{{ $userSubscription->cycle }}'"
                                            @endif class="relative flex flex-col items-center justify-center w-full">
                                            <div class="flex items-center justify-center flex-shrink-0 w-12 h-12 mx-auto bg-blue-100 rounded-full sm:mx-0 sm:h-10 sm:w-10">
                                                <svg class="w-6 h-6 text-blue-600" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><rect width="256" height="256" fill="none"/><circle cx="128" cy="120" r="40" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M63.8,199.37a72,72,0,0,1,128.4,0" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="200 128 224 152 248 128" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="8 128 32 104 56 128" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M32,104v24a96,96,0,0,0,174,56" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M224,152V128A96,96,0,0,0,50,72" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>
                                            </div>
                                            <div class="mt-3 mb-5 text-center">
                                                <h3 class="text-base font-semibold leading-6 text-gray-900" id="modal-title-{{ $plan->id }}">Switch Subscription Plans</h3>
                                                <div class="max-w-xs mt-2">
                                                    <p class="text-sm text-gray-500">Are you sure you want to change your current subscription plan?</p>
                                                </div>
                                            </div>
                                            <div class="relative flex items-center w-full space-x-3">
                                                <x-button x-on:click="$dispatch('close-modal', { id: 'change-plan-modal-{{ $plan->id }}' })" color="secondary" class="w-1/2">Cancel</x-button>
                                                <x-button wire:click="switchPlan('{{ $plan->id }}')" color="info" class="w-1/2">Yes, Switch Plans</x-button>
                                            </div>
                                        </div>
                                        <div
                                            x-show="billing_cycle_selected == '{{ $userSubscription?->cycle }}' && {{ ($userPlan && $plan->id == $userPlan->id) ? 'true' : 'false' }}"
                                            class="flex items-center justify-center">
                                            <p>You are currently on this plan</p>
                                        </div>
                                    </div>
                                </x-filament::modal>
                            @else
                                <x-billing.button x-on:click="
                                        if(billing_cycle_selected == 'month'){ openCheckout('{{ $plan->monthly_price_id }}'); }
                                        if(billing_cycle_selected == 'year'){ openCheckout('{{ $plan->yearly_price_id }}'); }
                                    "
                                    rounded="md" color="{{ config('devdojo.billing.style.color') }}"
                                >
                                    Upgrade to {{ $plan->name }}
                                </x-billing.button>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <p class="mt-8 flex items-center gap-1.5 text-xs text-gray-400 dark:text-neutral-500">
            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            Secure checkout powered by {{ config('devdojo.billing.settings.billing_provider') == 'stripe' ? 'Stripe' : 'Paddle' }} · Cancel anytime
        </p>

        <div x-show="fullScreenLoader" class="flex fixed inset-0 justify-center items-center w-screen h-screen z-[999999999]" x-cloak>
            <div class="absolute inset-0 z-10 w-screen h-screen bg-black opacity-50"></div>
            <div class="flex relative z-20 justify-center items-center px-3.5 py-2 bg-black bg-opacity-30 rounded-full">
                <svg class="w-4 h-4 text-white animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                <p x-text="fullScreenLoaderMessage" class="ml-2 font-medium text-white"></p>
            </div>
        </div>
    </div>
    @if(config('devdojo.billing.settings.billing_provider') == 'paddle')
        <script>
            window.paddle_public_key = '{{ config("devdojo.billing.keys.paddle.public_key") }}';

            window.injectPaddleCDN = function(){
                // only inject if the Paddle object is undefined
                if (typeof Paddle == 'undefined') {
                    const script = document.createElement('script');
                    script.src = 'https://cdn.paddle.com/paddle/v2/paddle.js';
                    document.head.appendChild(script);
                }
            }

            window.whenPaddleIsReady = function(callback){
                let paddleCheckInterval = setInterval(function() {
                    if (typeof Paddle !== 'undefined') {
                        clearInterval(paddleCheckInterval);
                        callback();
                    }
                }, 200);
            }

            window.initialize = function(){
                Paddle.Initialize({
                    token: paddle_public_key,
                    checkout: {
                        settings: {
                            displayMode: "overlay",
                            frameStyle: "width: 100%; min-width: 312px; background-color: transparent; border: none;",
                            locale: "en",
                            allowLogout: false
                        }
                    },
                    eventCallback: function(data) {
                        if (data.name == "checkout.completed") {
                            verifyPaddleTransaction(data.data);
                        }
                    }
                });

                if("{{ config('devdojo.billing.keys.paddle.env') }}" == 'sandbox') {
                    Paddle.Environment.set('sandbox');
                }
            }

            window.verifyPaddleTransaction = function(data) {
                window.Livewire.dispatch('verifyPaddleTransaction', { transactionId: data.transaction_id });
            }

            window.savePaddleSubscription = function(transactionId){
                Paddle.Checkout.close();
                window.dispatchEvent(new CustomEvent('loader-show'));
                window.dispatchEvent(new CustomEvent('loader-message', { detail: { message: 'Verifying Subscription' }}));
                window.Livewire.dispatch('savePaddleSubscription', { transactionId: transactionId });
            }

            window.closeLoader = function(){
               window.dispatchEvent(new CustomEvent('loader-hide'));
            }

            window.openCheckout = function(priceId) {
                if(paddle_public_key){
                    Paddle.Checkout.open({
                        items: [{
                            priceId: priceId,
                            quantity: 1
                        }],
                        customer: {
                            email: '{{ auth()->user()->email }}'
                        },
                    });
                } else {
                    alert('Paddle API keys and tokens must be set');
                }
            }

            document.addEventListener('livewire:navigated', () => {
                injectPaddleCDN();
                whenPaddleIsReady(function(){
                    initialize();
                });
            });

            document.addEventListener('DOMContentLoaded', function() {
                injectPaddleCDN();
                whenPaddleIsReady(function(){

                    initialize();
                });
            });
        </script>
    @endif
</section>
