{{--
    Filter dropdown pada strip toolbar tabel Livewire (DESIGN.md §7.5).

    <x-admin.filter-select id="formasi-filter-rm" model="rmFilter" label="RM Band" all-label="Semua RM Band" icon="fas fa-layer-group" :options="['RM-1' => 'RM-1']" />
    options = [nilai => label]; label dipakai sebagai label tersembunyi untuk pembaca layar.

    show-label : true menampilkan label di atas kolom (untuk panel filter toolbar), sehingga pengguna tahu bidang
                 mana yang disaring; bawaan false (label hanya untuk pembaca layar, keluaran tidak berubah).
    label-icon : bersama show-label, label bergaya Daftar Karyawan (kecil, tebal, dengan ikon di depan teks).
    clearable  : true menampilkan tombol "×" di dalam kolom bila ada pilihan, untuk menghapus pilihan itu saja.
    value      : nilai model saat ini; diperlukan oleh clearable (komponen anonim tidak membaca state Livewire).
--}}
@props(['id', 'model', 'label', 'allLabel', 'options', 'icon' => 'fas fa-filter', 'minWidth' => 'min-w-[150px]', 'showLabel' => false, 'labelIcon' => false, 'clearable' => false, 'value' => ''])

@php
    $canClear = $clearable && (string) $value !== '';
    $items = [['value' => '', 'label' => (string) $allLabel]];
    foreach ($options as $optionValue => $optionLabel) {
        $items[] = ['value' => (string) $optionValue, 'label' => (string) $optionLabel];
    }
    $selectedLabel = (string) $allLabel;
    foreach ($items as $item) {
        if ($item['value'] === (string) $value) {
            $selectedLabel = $item['label'];
            break;
        }
    }
    $listboxId = $id.'-listbox';
@endphp

@if ($showLabel)
<div class="flex-1 sm:flex-initial {{ $minWidth }}">
    @if ($labelIcon)
        <label for="{{ $id }}" class="block text-[11px] font-semibold text-surface-700 mb-1"><i class="{{ $icon }} text-surface-400 text-[10px] mr-1" aria-hidden="true"></i> {{ $label }}</label>
    @else
        <label for="{{ $id }}" class="mb-1 block text-xs font-medium text-surface-600">{{ $label }}</label>
    @endif
    <div class="relative"
@else
<div class="relative flex-1 sm:flex-initial {{ $minWidth }}"
@endif
    x-data="{
        open: false,
        selected: @js((string) $value),
        model: @js((string) $model),
        items: @js($items),
        activeIndex: 0,
        panelStyle: '',
        init() {
            if (typeof $wire !== 'undefined') {
                const liveValue = $wire.get(this.model);
                if (liveValue !== undefined && liveValue !== null) {
                    this.selected = String(liveValue);
                }
                $watch('$wire.' + this.model, val => {
                    this.selected = String(val ?? '');
                });
            }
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
                const list = this.$refs.list;
                const el = list?.querySelector(`[data-option-index='${this.activeIndex}']`);
                if (el) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        },
        openMenu(preferredIndex = null) {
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
            this.selected = String(val);
            this.close(true);
            if (typeof $wire !== 'undefined') {
                $wire.set(this.model, String(val));
            }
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
@if (! $showLabel)
    <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
@endif
    <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-surface-500"><i class="{{ $icon }} text-[11px]" aria-hidden="true"></i></div>
    <button type="button"
        id="{{ $id }}"
        x-ref="trigger"
        data-filter-model="{{ $model }}"
        role="combobox"
        aria-haspopup="listbox"
        aria-controls="{{ $listboxId }}"
        :aria-expanded="open.toString()"
        @click="open ? close() : openMenu()"
        @keydown.arrow-down.prevent="open ? move(1) : openMenu()"
        @keydown.arrow-up.prevent="open ? move(-1) : openMenu(items.length - 1)"
        @keydown.enter.prevent="open ? select(items[activeIndex].value) : openMenu()"
        @keydown.space.prevent="open ? select(items[activeIndex].value) : openMenu()"
        @keydown.home.prevent="if (open) { activeIndex = 0; scrollActive(); }"
        @keydown.end.prevent="if (open) { activeIndex = items.length - 1; scrollActive(); }"
        @keydown.tab="if (open) close()"
        class="w-full text-left pl-7.5 {{ $canClear ? 'pr-14' : 'pr-7' }} py-2 bg-white border border-surface-300 rounded-xl text-xs text-surface-800 focus:outline-none focus:ring-2 focus:ring-primary-100 focus:border-primary-600 transition cursor-pointer shadow-2xs truncate"
        :class="open ? 'border-primary-600 ring-2 ring-primary-100' : ''">
        <span class="block truncate" x-text="currentLabel">{{ $selectedLabel }}</span>
    </button>
    @if ($canClear)
        <button type="button" wire:click="$set('{{ $model }}', '')" aria-label="Hapus pilihan {{ $label }}" class="absolute inset-y-0 right-6 flex w-8 items-center justify-center text-surface-400 hover:text-danger cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"><i class="fas fa-times text-[10px]" aria-hidden="true"></i></button>
    @endif
    <div class="absolute inset-y-0 right-0 pr-2.5 flex items-center pointer-events-none text-surface-500"><i class="fas fa-chevron-down text-[10px] transition-transform duration-150" :class="open ? 'rotate-180 text-primary-600' : ''" aria-hidden="true"></i></div>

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
        <ul x-ref="list" id="{{ $listboxId }}" role="listbox" aria-label="{{ $label }}" class="max-h-60 overflow-y-auto py-1 scrollbar-soft divide-y divide-surface-50">
            @foreach ($items as $index => $item)
                <li role="option"
                    data-option-index="{{ $index }}"
                    :aria-selected="(String(selected) === String(items[{{ $index }}].value)).toString()"
                    @click="select(items[{{ $index }}].value)"
                    @mouseenter="activeIndex = {{ $index }}"
                    class="px-3 py-2 text-xs cursor-pointer transition flex items-center justify-between gap-2"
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
@if ($showLabel)
    </div>
@endif
</div>
