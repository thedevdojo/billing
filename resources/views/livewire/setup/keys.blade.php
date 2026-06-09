<div class="space-y-6">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Payment provider</label>
        <select wire:model.live="billing_provider" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none">
            <option value="stripe">Stripe</option>
            <option value="paddle">Paddle</option>
        </select>
    </div>

    <div x-data="{ provider: @entangle('billing_provider').live }">
        <div x-show="provider === 'stripe'" class="space-y-4">
            <h3 class="text-sm font-semibold text-gray-900">Stripe keys</h3>
            <input type="text" wire:model.live.debounce.700ms="stripe_publishable_key" placeholder="Publishable key" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <input type="password" wire:model.live.debounce.700ms="stripe_secret_key" placeholder="Secret key" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <input type="password" wire:model.live.debounce.700ms="stripe_webhook_secret" placeholder="Webhook secret" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
        </div>

        <div x-show="provider === 'paddle'" class="space-y-4">
            <h3 class="text-sm font-semibold text-gray-900">Paddle keys</h3>
            <input type="text" wire:model.live.debounce.700ms="paddle_vendor_id" placeholder="Vendor ID" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <input type="password" wire:model.live.debounce.700ms="paddle_api_key" placeholder="API key" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <input type="text" wire:model.live.debounce.700ms="paddle_public_key" placeholder="Client-side token" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <input type="password" wire:model.live.debounce.700ms="paddle_webhook_secret" placeholder="Webhook secret" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
            <select wire:model.live="paddle_env" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none">
                <option value="sandbox">Sandbox</option>
                <option value="production">Production</option>
            </select>
        </div>
    </div>

    <p class="text-xs text-gray-500">Keys are written to <code>config/devdojo/billing/keys.php</code>. For production, prefer setting them via environment variables.</p>
</div>
