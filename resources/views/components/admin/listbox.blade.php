{{--
    Custom plantation-green dropdown listbox replacing visible native <select> controls (DESIGN.md §7.5).
    Eliminates OS/browser blue option highlight while preserving keyboard ARIA combobox/listbox navigation,
    Livewire $wire bindings (live and deferred), Alpine parent xModel bindings, and dynamic option updates.
--}}
@props([
    'id' => null,
    'label' => 'Pilih opsi',
    'options' => [],
    'value' => '',
    'placeholder' => null,
    'model' => null,
    'live' => true,
    'xModel' => null,
    'disabled' => false,
    'disabledExpr' => null,
    'required' => false,
    'invalid' => false,
    'icon' => null,
    'iconClass' => 'text-surface-500',
    'title' => null,
    'variant' => 'form',
    'emptyText' => null,
])

@php
    $listboxControlId = $id ?? 'listbox-'.uniqid();
    $listboxPanelId = $listboxControlId.'-listbox';
    $items = [];

    if ($placeholder !== null && $placeholder !== '') {
        $items[] = ['value' => '', 'label' => (string) $placeholder, 'disabled' => false];
    }

    foreach ($options as $key => $opt) {
        if (is_array($opt) && array_key_exists('value', $opt)) {
            $items[] = [
                'value' => (string) $opt['value'],
                'label' => (string) ($opt['label'] ?? $opt['value']),
                'disabled' => (bool) ($opt['disabled'] ?? false),
            ];
        } else {
            $items[] = [
                'value' => (string) $key,
                'label' => (string) $opt,
                'disabled' => false,
            ];
        }
    }

    $resolvedValue = (string) ($value ?? '');
    $selectedLabel = '';
    foreach ($items as $item) {
        if ($item['value'] === $resolvedValue) {
            $selectedLabel = $item['label'];
            break;
        }
    }
    if ($selectedLabel === '' && $items !== []) {
        $selectedLabel = $items[0]['label'];
    }

    $triggerPadding = match ($variant) {
        'pagination' => 'pl-2.5 pr-6 py-0 h-7',
        'compact' => 'pl-2.5 pr-7 py-0 h-8',
        'inline' => 'py-0.5 pl-0 pr-5',
        'mutasi' => $icon ? 'pl-9.5 pr-8 py-2.5' : 'px-3.5 pr-8 py-2.5',
        default => $icon ? 'pl-9 pr-8 py-2.5 min-h-[40px]' : 'px-3.5 pr-8 py-2.5 min-h-[40px]',
    };

    $triggerBase = match ($variant) {
        'pagination' => 'w-16 text-left bg-white border border-surface-300 rounded-md text-xs leading-none text-surface-800 focus:outline-none focus:ring-2 focus:ring-primary-100 focus:border-primary-600 shadow-2xs',
        'compact' => 'w-full text-left bg-white border border-surface-300 rounded-lg text-xs font-medium text-surface-800 focus:outline-none focus:ring-2 focus:ring-primary-100 focus:border-primary-600 shadow-2xs',
        'inline' => 'inline-flex items-center text-left bg-transparent font-bold text-surface-900 text-xs rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
        'mutasi' => 'w-full text-left rounded-xl border bg-white text-surface-800 text-xs sm:text-sm font-medium focus:outline-none transition '.($invalid ? 'border-danger focus:border-danger focus:ring-2 focus:ring-danger-200' : 'border-surface-300 focus:border-primary-600 focus:ring-2 focus:ring-primary-100'),
        default => 'w-full text-left bg-surface-50/70 border '.($invalid ? 'border-danger ring-2 ring-danger/20' : 'border-surface-200').' rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition',
    };

    $openRingClass = match ($variant) {
        'inline' => 'text-primary-700',
        'mutasi' => $invalid ? 'border-danger ring-2 ring-danger-200' : 'border-primary-600 ring-2 ring-primary-100',
        'compact', 'pagination' => 'border-primary-600 ring-2 ring-primary-100',
        default => 'bg-white border-primary-500 ring-2 ring-primary-500/30',
    };
    $wrapperClass = match ($variant) {
        'inline' => 'relative inline-flex items-center',
        'pagination' => 'relative inline-block',
        default => 'relative',
    };
@endphp

<div {{ $attributes->merge(['class' => $wrapperClass]) }}
    x-data="{
        open: false,
        selected: @js($resolvedValue),
        ssrLabel: @js($selectedLabel),
        model: @js($model),
        isLive: @js((bool) $live),
        activeIndex: 0,
        domTick: 0,
        _observer: null,
        panelStyle: '',
        init() {
            @if ($xModel)
                this.selected = String(({{ $xModel }}) ?? '');
                this.$watch('{{ $xModel }}', val => {
                    this.selected = String(val ?? '');
                });
            @elseif ($model)
                if (typeof $wire !== 'undefined') {
                    const liveVal = $wire.get(this.model);
                    if (liveVal !== undefined && liveVal !== null) {
                        this.selected = String(liveVal);
                    }
                    $watch('$wire.' + this.model, val => {
                        this.selected = String(val ?? '');
                    });
                }
            @endif
            if (this.$refs.list && typeof MutationObserver !== 'undefined') {
                this._observer = new MutationObserver(() => { this.domTick++; });
                this._observer.observe(this.$refs.list, {
                    childList: true,
                    subtree: true,
                    characterData: true,
                    attributes: true,
                    attributeFilter: ['data-option-label', 'data-option-value', 'aria-disabled'],
                });
            }
        },
        destroy() {
            this._observer?.disconnect();
            this._observer = null;
        },
        optionNodes() {
            void this.domTick;
            if (!this.$refs.list) return [];
            return [...this.$refs.list.querySelectorAll('[data-option-value]')];
        },
        enabledNodes() {
            return this.optionNodes().filter(el => el.getAttribute('aria-disabled') !== 'true');
        },
        get currentLabel() {
            void this.domTick;
            const nodes = this.optionNodes();
            const match = nodes.find(el => String(el.dataset.optionValue ?? '') === String(this.selected));
            if (match) return match.dataset.optionLabel ?? match.textContent.trim();
            return this.ssrLabel || (nodes[0]?.dataset.optionLabel ?? '');
        },
        isControlDisabled() {
            @if ($disabled)
                return true;
            @elseif ($disabledExpr)
                return !!({{ $disabledExpr }});
            @else
                return false;
            @endif
        },
        positionPanel() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const height = this.$refs.panel.offsetHeight || 220;
            const minWidth = {{ $variant === 'pagination' ? '72' : ($variant === 'inline' ? '130' : 'Math.max(rect.width, 180)') }};
            const panelWidth = Math.min(Math.max(rect.width, minWidth), window.innerWidth - 16);
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - panelWidth - 8));
            const below = window.innerHeight - rect.bottom - 8;
            const opensUp = below < height && rect.top - 8 > below;
            const pos = opensUp
                ? `bottom:${window.innerHeight - rect.top + 4}px`
                : `top:${rect.bottom + 4}px`;
            this.panelStyle = `left:${left}px;min-width:${Math.max(rect.width, minWidth)}px;max-width:${Math.min(Math.max(rect.width, 360), window.innerWidth - 16)}px;${pos}`;
        },
        scrollActive() {
            this.$nextTick(() => {
                const enabled = this.enabledNodes();
                const el = enabled[this.activeIndex];
                if (el) el.scrollIntoView({ block: 'nearest' });
            });
        },
        openMenu(preferred = null) {
            if (this.isControlDisabled()) return;
            const enabled = this.enabledNodes();
            if (!enabled.length) return;
            const currentIdx = enabled.findIndex(el => String(el.dataset.optionValue ?? '') === String(this.selected));
            this.activeIndex = preferred !== null ? Math.max(0, Math.min(preferred, enabled.length - 1)) : (currentIdx >= 0 ? currentIdx : 0);
            this.open = true;
            this.panelStyle = 'visibility:hidden';
            this.$nextTick(() => {
                this.positionPanel();
                this.scrollActive();
            });
        },
        close(returnFocus = false) {
            this.open = false;
            if (returnFocus) {
                this.$nextTick(() => this.$refs.trigger?.focus());
            }
        },
        selectValue(val) {
            const next = String(val ?? '');
            this.selected = next;
            this.close(true);
            @if ($xModel)
                {{ $xModel }} = next;
            @elseif ($model)
                if (typeof $wire !== 'undefined') {
                    this.isLive ? $wire.set(this.model, next) : $wire.set(this.model, next, false);
                }
            @endif
        },
        selectActive() {
            const enabled = this.enabledNodes();
            const target = enabled[this.activeIndex];
            if (target) {
                this.selectValue(target.dataset.optionValue ?? '');
            }
        },
        move(step) {
            const enabled = this.enabledNodes();
            if (!enabled.length) return;
            this.activeIndex = (this.activeIndex + step + enabled.length) % enabled.length;
            this.scrollActive();
        }
    }"
    @keydown.escape="if (open) { $event.stopPropagation(); close(true); }"
    @click.outside="if (open) close()"
    @scroll.window.capture="if (open && $event.target !== $refs.list) close()"
    @resize.window="if (open) positionPanel()">
    @if ($icon)
        <div class="pointer-events-none absolute inset-y-0 left-0 pl-3.5 flex items-center {{ $iconClass }}">
            <i class="{{ $icon }} text-xs" aria-hidden="true"></i>
        </div>
    @endif

    <button type="button"
        id="{{ $listboxControlId }}"
        x-ref="trigger"
        role="combobox"
        aria-haspopup="listbox"
        aria-controls="{{ $listboxPanelId }}"
        aria-label="{{ $label }}"
        @if ($required) aria-required="true" @endif
        @if ($title) title="{{ $title }}" @endif
        @if ($disabled) disabled @elseif ($disabledExpr) :disabled="{{ $disabledExpr }}" @endif
        :aria-expanded="open.toString()"
        @click="open ? close() : openMenu()"
        @keydown.arrow-down.prevent="open ? move(1) : openMenu()"
        @keydown.arrow-up.prevent="open ? move(-1) : openMenu(enabledNodes().length - 1)"
        @keydown.enter.prevent="open ? selectActive() : openMenu()"
        @keydown.space.prevent="open ? selectActive() : openMenu()"
        @keydown.home.prevent="if (open) { activeIndex = 0; scrollActive(); }"
        @keydown.end.prevent="if (open) { activeIndex = Math.max(0, enabledNodes().length - 1); scrollActive(); }"
        @keydown.tab="if (open) close()"
        class="{{ $triggerBase }} {{ $triggerPadding }} cursor-pointer disabled:bg-surface-100 disabled:text-surface-500 disabled:cursor-not-allowed disabled:opacity-75 truncate"
        :class="open ? '{{ $openRingClass }}' : ''">
        <span class="block truncate" x-text="currentLabel">{{ $selectedLabel }}</span>
    </button>

    <div class="pointer-events-none absolute inset-y-0 right-0 {{ $variant === 'inline' ? 'pr-0.5' : ($variant === 'pagination' ? 'pr-1.5' : ($variant === 'compact' ? 'pr-2.5' : 'pr-3')) }} flex items-center text-surface-500">
        <i class="fas fa-chevron-down text-[10px] transition-transform duration-150" :class="open ? 'rotate-180 text-primary-600' : ''" aria-hidden="true"></i>
    </div>

    <div x-show="open"
        x-cloak
        x-ref="panel"
        :style="open ? panelStyle : 'display:none;'"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 -translate-y-1 scale-95"
        class="fixed z-50 rounded-xl bg-white border border-surface-200 shadow-xl ring-1 ring-surface-900/5 overflow-hidden">
        <ul x-ref="list" id="{{ $listboxPanelId }}" role="listbox" aria-label="{{ $label }}" class="max-h-60 overflow-y-auto py-1 scrollbar-soft divide-y divide-surface-50">
            @foreach ($items as $index => $item)
                @if ($item['disabled'])
                    <li role="option"
                        data-option-value="{{ $item['value'] }}"
                        data-option-label="{{ $item['label'] }}"
                        aria-disabled="true"
                        class="px-3.5 py-2 text-xs text-surface-400 cursor-not-allowed select-none">
                        <span class="truncate block">{{ $item['label'] }}</span>
                    </li>
                @else
                    <li role="option"
                        data-option-value="{{ $item['value'] }}"
                        data-option-label="{{ $item['label'] }}"
                        :aria-selected="(String(selected) === String($el.dataset.optionValue)).toString()"
                        @click="selectValue($el.dataset.optionValue)"
                        @mouseenter="activeIndex = enabledNodes().indexOf($el)"
                        class="px-3.5 py-2 text-xs cursor-pointer transition flex items-center justify-between gap-2"
                        :class="String(selected) === String($el.dataset.optionValue)
                            ? 'bg-primary-100/70 text-primary-900 font-semibold'
                            : (activeIndex === enabledNodes().indexOf($el)
                                ? 'bg-primary-50 text-primary-800 font-medium'
                                : 'text-surface-700 hover:bg-primary-50 hover:text-primary-800')">
                        <span class="truncate">{{ $item['label'] }}</span>
                        <i x-show="String(selected) === String($el.dataset.optionValue)" x-cloak class="fas fa-check text-primary-600 text-[10px] shrink-0" aria-hidden="true"></i>
                    </li>
                @endif
            @endforeach
        </ul>
        @if ($emptyText && count(array_filter($items, fn ($i) => ! $i['disabled'] && $i['value'] !== '')) === 0)
            <div class="px-3.5 py-2.5 text-center text-xs text-surface-500 border-t border-surface-100">{{ $emptyText }}</div>
        @endif
    </div>
</div>
