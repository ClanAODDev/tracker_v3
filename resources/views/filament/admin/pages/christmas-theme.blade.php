<x-filament-panels::page>
    <div class="space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <label class="flex cursor-pointer items-start gap-3">
            <input type="checkbox" wire:model.live="enabled" class="mt-1 size-4 cursor-pointer" style="accent-color: var(--primary-600)">
            <span>
                <span class="block font-medium text-gray-950 dark:text-white">Show the Christmas theme to everyone</span>
                <span class="block text-sm text-gray-500 dark:text-gray-400">
                    Off by default. Overrides the date while on. Changes save as soon as you flip the switch. Users can still opt out in their settings.
                </span>
            </span>
        </label>
    </div>
</x-filament-panels::page>
