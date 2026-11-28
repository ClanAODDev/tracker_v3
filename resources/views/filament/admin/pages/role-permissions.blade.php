<x-filament-panels::page>
    <style>
        .rp-wrap { max-height: 75vh; overflow: auto; border: 1px solid var(--gray-200); border-radius: 0.75rem; background: var(--color-white, #fff); }
        .dark .rp-wrap { border-color: rgb(255 255 255 / 0.1); background: var(--gray-900); }
        .rp-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; }
        .rp-table th, .rp-table td { padding: 0.5rem 0.75rem; border-bottom: 1px solid var(--gray-100); }
        .dark .rp-table th, .dark .rp-table td { border-bottom-color: rgb(255 255 255 / 0.05); }
        .rp-table thead th { position: sticky; top: 0; z-index: 2; background: var(--gray-50); font-weight: 600; text-align: center; white-space: nowrap; }
        .dark .rp-table thead th { background: var(--gray-800); }
        .rp-table thead th:first-child, .rp-ability { text-align: left; }
        .rp-group th { background: var(--gray-50); text-align: left; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.05em; text-transform: uppercase; color: var(--gray-500); }
        .dark .rp-group th { background: rgb(255 255 255 / 0.03); color: var(--gray-400); }
        .rp-ability { min-width: 16rem; }
        .rp-ability span { cursor: help; border-bottom: 1px dotted var(--gray-300); }
        .rp-cell { text-align: center; width: 8rem; position: relative; }
        .rp-cell input { width: 1rem; height: 1rem; accent-color: var(--primary-600); cursor: pointer; }
        .rp-cell input:disabled { cursor: not-allowed; opacity: 0.6; }
        .rp-custom { background: color-mix(in srgb, var(--warning-400) 18%, transparent); }
        .rp-dirty { box-shadow: inset 0 0 0 2px var(--primary-500); }
        .rp-reset { margin-left: 0.375rem; font-size: 0.75rem; color: var(--gray-500); cursor: pointer; background: none; border: 0; padding: 0; }
        .rp-reset:hover { color: var(--primary-600); }
        .rp-legend { display: flex; flex-wrap: wrap; gap: 1rem; font-size: 0.8125rem; color: var(--gray-500); align-items: center; }
        .rp-swatch { display: inline-block; width: 0.875rem; height: 0.875rem; border-radius: 0.25rem; vertical-align: middle; margin-right: 0.375rem; }
    </style>

    <div class="rp-legend">
        <span><span class="rp-swatch rp-custom"></span>Differs from the default</span>
        <span><span class="rp-swatch rp-dirty"></span>Unsaved change</span>
        <span>↺ resets one cell to its default</span>
        <span>Hover an ability for what it allows</span>
    </div>

    <div class="rp-wrap">
        <table class="rp-table">
            <thead>
                <tr>
                    <th scope="col">Ability</th>
                    @foreach ($roles as $role)
                        <th scope="col">{{ $role->getLabel() }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($groups as $group => $abilities)
                    <tr class="rp-group">
                        <th colspan="{{ count($roles) + 1 }}" scope="colgroup">{{ $group }}</th>
                    </tr>
                    @foreach ($abilities as $ability)
                        <tr wire:key="row-{{ $ability->value }}">
                            <th scope="row" class="rp-ability" style="font-weight: 500;">
                                <span x-tooltip="{ content: @js($ability->description()), theme: $store.theme }">{{ $ability->label() }}</span>
                            </th>
                            @foreach ($roles as $role)
                                @php
                                    $granted = (bool) ($grants[$role->value][$ability->value] ?? false);
                                    $default = in_array($ability->value, $defaults[$role->value], true);
                                    $locked = \App\Filament\Admin\Pages\RolePermissions::isLocked($role, $ability);
                                    $dirty = $granted !== (bool) ($saved[$role->value][$ability->value] ?? false);
                                @endphp
                                <td @class(['rp-cell', 'rp-custom' => $granted !== $default && ! $locked, 'rp-dirty' => $dirty])>
                                    <input
                                        type="checkbox"
                                        wire:model.live="grants.{{ $role->value }}.{{ $ability->value }}"
                                        aria-label="{{ $role->getLabel() }}: {{ $ability->label() }}"
                                        @disabled($locked)
                                    >
                                    @if ($granted !== $default && ! $locked)
                                        <button
                                            type="button"
                                            class="rp-reset"
                                            wire:click="resetCell({{ $role->value }}, @js($ability->value))"
                                            title="Reset to the default ({{ $default ? 'on' : 'off' }})"
                                            aria-label="Reset {{ $role->getLabel() }}: {{ $ability->label() }} to the default"
                                        >↺</button>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
