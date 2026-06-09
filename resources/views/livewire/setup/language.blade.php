<div class="space-y-6">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Checkout heading</label>
        <input type="text" wire:model.live.debounce.500ms="header" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Checkout description</label>
        <textarea wire:model.live.debounce.500ms="description" rows="2" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none"></textarea>
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Sidebar description</label>
        <textarea wire:model.live.debounce.500ms="sidebar_description" rows="2" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none"></textarea>
    </div>

    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700">Notification banner (optional)</label>
        <input type="text" wire:model.live.debounce.500ms="notification" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-gray-900 focus:outline-none" />
    </div>
</div>
