<div class="space-y-6">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Accent color</label>
        <select wire:model.live="color" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none">
            @foreach($colors as $c)
                <option value="{{ $c }}">{{ ucfirst($c) }}</option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-gray-500">Used for plan card highlights and the subscribe button.</p>
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Logo height (px)</label>
        <input type="number" wire:model.live.debounce.500ms="logo_height" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
    </div>
</div>
