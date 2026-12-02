@props([
    'name',
    'label' => null,
    'options' => [], // Flat array or key-value array
    'selected' => '',
    'required' => false,
    'icon' => null,
    'hint' => null,
    'placeholder' => '-- Pilih --'
])

@php
    $hasError = $errors->has($name);
    $isIndexed = $options !== [] && array_keys($options) === range(0, count($options) - 1);
    $items = [];
    if ($placeholder !== null && $placeholder !== '') {
        $items[] = ['value' => '', 'label' => (string) $placeholder];
    }
    foreach ($options as $val => $text) {
        $optValue = $isIndexed ? (string) $text : (string) $val;
        $items[] = ['value' => $optValue, 'label' => (string) $text];
    }

    $resolvedValue = (string) old($name, $selected);
    $selectedLabel = '';
    foreach ($items as $item) {
        if ($item['value'] === $resolvedValue) {
            $selectedLabel = $item['label'];
            break;
        }
    }
    if ($selectedLabel === '' && $items !== []) {
        $selectedLabel = $items[0]['label'];
        $resolvedValue = $items[0]['value'];
    }
    $listboxId = $name.'-listbox';
    $nativeId = $name.'-native';
@endphp
<div x-data="{
        open: false,
        selected: @js($resolvedValue),
        items: @js($items),
        activeIndex: 0,
        panelStyle: '',
        isDisabled: false,
        init() {
            this.$nextTick(() => {
                if (this.$refs.nativeSelect) {
                    this.isDisabled = !!this.$refs.nativeSelect.disabled;
                    const currentVal = this.$refs.nativeSelect.value;
                    if (currentVal !== undefined && currentVal !== null) {
                        this.selected = String(currentVal);
                    }
                }
            });
        },
        get currentLabel() {
            const match = this.items.find(i => String(i.value) === String(this.selected));
            return match ? match.label : (this.items[0]?.label ?? '');
        },
        positionPanel() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const height = this.$refs.panel.offsetHeight || 240;
            const panelWidth = Math.min(Math.max(rect.width, 220), window.innerWidth - 16);
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - panelWidth - 8));
            const below = window.innerHeight - rect.bottom - 8;
            const opensUp = below < height && rect.top - 8 > below;
            const pos = opensUp
                ? `bottom:${window.innerHeight - rect.top + 4}px`
                : `top:${rect.bottom + 4}px`;
            this.panelStyle = `left:${left}px;min-width:${rect.width}px;max-width:${Math.min(Math.max(rect.width, 320), window.innerWidth - 16)}px;${pos}`;
        },
        scrollActive() {
            this.$nextTick(() => {
                const el = this.$refs.list?.querySelector(`[data-option-index='${this.activeIndex}']`);
                if (el) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        },
        openMenu(preferredIndex = null) {
            if (this.isDisabled || !this.items.length) return;
            const currentIdx = this.items.findIndex(i => String(i.value) === String(this.selected));
            this.activeIndex = preferredIndex !== null ? preferredIndex : (currentIdx >= 0 ? currentIdx : 0);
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
        select(val) {
            const next = String(val);
            this.selected = next;
            if (this.$refs.nativeSelect) {
                this.$refs.nativeSelect.value = next;
                this.$refs.nativeSelect.dispatchEvent(new Event('input', { bubbles: true }));
                this.$refs.nativeSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            this.close(true);
        },
        move(step) {
            if (!this.items.length) return;
            this.activeIndex = (this.activeIndex + step + this.items.length) % this.items.length;
            this.scrollActive();
        }
    }"
    @keydown.escape="if (open) { $event.stopPropagation(); close(true); }"
    @click.outside="if (open) close()"
    @scroll.window.capture="if (open && $event.target !== $refs.list) close()"
    @resize.window="if (open) positionPanel()">
    @if($label || isset($headerRight))
    <div class="flex items-center justify-between mb-1.5">
        @if($label)
        <label for="{{ $name }}" class="block text-xs font-bold text-surface-700">
            {{ $label }} @if($required) <span class="text-danger">*</span> @endif
        </label>
        @endif
        @if(isset($headerRight))
            {{ $headerRight }}
        @endif
    </div>
    @endif

    <div class="relative">
        @if($icon)
        <span class="absolute left-3.5 inset-y-0 flex items-center text-surface-500 text-xs pointer-events-none">
            <i class="{{ $icon }}" aria-hidden="true"></i>
        </span>
        @endif

        <select
            x-ref="nativeSelect"
            id="{{ $nativeId }}"
            name="{{ $name }}"
            tabindex="-1"
            aria-hidden="true"
            {{ $required ? 'required aria-required=true' : '' }}
            @change="selected = String($event.target.value ?? '')"
            {{ $attributes->except('class')->merge(['class' => 'sr-only']) }}
        >
            @foreach($items as $item)
                <option value="{{ $item['value'] }}" {{ $resolvedValue === $item['value'] ? 'selected' : '' }}>
                    {{ $item['label'] }}
                </option>
            @endforeach
        </select>

        <button
            type="button"
            id="{{ $name }}"
            x-ref="trigger"
            data-form-select="{{ $name }}"
            role="combobox"
            aria-haspopup="listbox"
            aria-controls="{{ $listboxId }}"
            :aria-expanded="open.toString()"
            :disabled="isDisabled"
            @if($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
            @click="open ? close() : openMenu()"
            @keydown.arrow-down.prevent="open ? move(1) : openMenu()"
            @keydown.arrow-up.prevent="open ? move(-1) : openMenu(items.length - 1)"
            @keydown.enter.prevent="open ? select(items[activeIndex].value) : openMenu()"
            @keydown.space.prevent="open ? select(items[activeIndex].value) : openMenu()"
            @keydown.home.prevent="if (open) { activeIndex = 0; scrollActive(); }"
            @keydown.end.prevent="if (open) { activeIndex = items.length - 1; scrollActive(); }"
            @keydown.tab="if (open) close()"
            {{ $attributes->only('class')->merge([
                'class' => 'w-full text-left py-2.5 min-h-[42px] bg-surface-50/70 border '.($hasError ? 'border-danger ring-2 ring-danger/20' : 'border-surface-200').' rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition cursor-pointer disabled:bg-surface-100 disabled:text-surface-500 disabled:cursor-not-allowed truncate ' . ($icon ? 'pl-9 pr-8' : 'px-3.5 pr-8')
            ]) }}
            :class="open ? 'bg-white border-primary-500 ring-2 ring-primary-500/30' : ''"
        >
            <span class="block truncate" x-text="currentLabel">{{ $selectedLabel }}</span>
        </button>

        <div class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-surface-500">
            <i class="fas fa-chevron-down text-[10px] transition-transform duration-150" :class="open ? 'rotate-180 text-primary-600' : ''" aria-hidden="true"></i>
        </div>

        <div x-show="open"
            x-cloak
            x-ref="panel"
            :style="panelStyle"
            x-transition:enter="transition ease-out duration-100"
            x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-75"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 -translate-y-1 scale-95"
            class="fixed z-50 rounded-xl bg-white border border-surface-200 shadow-xl ring-1 ring-surface-900/5 overflow-hidden">
            <ul x-ref="list" id="{{ $listboxId }}" role="listbox" aria-label="{{ $label ?? $name }}" class="max-h-60 overflow-y-auto py-1 scrollbar-soft divide-y divide-surface-50">
                @foreach($items as $index => $item)
                    <li role="option"
                        data-option-index="{{ $index }}"
                        :aria-selected="(String(selected) === String(items[{{ $index }}].value)).toString()"
                        @click="select(items[{{ $index }}].value)"
                        @mouseenter="activeIndex = {{ $index }}"
                        class="px-3.5 py-2 text-xs sm:text-sm cursor-pointer transition flex items-center justify-between gap-2"
                        :class="String(selected) === String(items[{{ $index }}].value)
                            ? 'bg-primary-100/70 text-primary-900 font-semibold'
                            : (activeIndex === {{ $index }}
                                ? 'bg-primary-50 text-primary-800 font-medium'
                                : 'text-surface-700 hover:bg-primary-50 hover:text-primary-800')">
                        <span class="truncate">{{ $item['label'] }}</span>
                        <i x-show="String(selected) === String(items[{{ $index }}].value)" x-cloak class="fas fa-check text-primary-600 text-[10px] shrink-0" aria-hidden="true"></i>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    @if($hint)
        <p class="text-[10px] text-surface-500 mt-1">{{ $hint }}</p>
    @endif

    @error($name)
        <p id="{{ $name }}-error" class="text-danger-700 text-sm mt-1">{{ $message }}</p>
    @enderror
</div>
