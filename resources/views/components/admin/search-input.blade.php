@props([
    'name' => 'search',
    'id' => null,
    'model' => null,
    'value' => null,
    'placeholder' => 'Cari data...',
    'shortcut' => '/',
    'clearUrl' => null,
    'debounce' => '300ms',
    'maxlength' => null,
    'xModel' => null, // ekspresi Alpine milik komponen induk (penyaringan di peramban tanpa server); menggantikan model Livewire dan formulir
    'label' => null, // nama aksesibel bila tidak ada label terlihat
    'containerClass' => 'relative flex-1',
])

@php
    $resolvedId = $id ?? ($model ? 'search_' . str_replace('.', '_', $model) : 'search_' . $name);
    $resolvedValue = $value ?? ($name ? request($name, '') : '');
    $resolvedClearUrl = $clearUrl ?? ($name ? request()->fullUrlWithQuery([$name => null]) : null);
    $debounceMs = max(0, (int) preg_replace('/[^0-9]/', '', (string) $debounce)) ?: 300;
@endphp

<div class="{{ $containerClass }}"
    @if($model && !$xModel)
        wire:ignore
        wire:key="search-input-{{ $resolvedId }}"
    @endif
    @if($shortcut)
        @keydown.window="if ($event.key === '{{ $shortcut }}' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) && $refs.searchInput && $refs.searchInput.offsetParent !== null) { $event.preventDefault(); $refs.searchInput.focus(); }"
    @endif
    x-data="{
        @if($xModel)
        get hasValue() { return !!({{ $xModel }}); },
        clear() { {{ $xModel }} = ''; $refs.searchInput.focus(); },
        @elseif($model)
        value: '',
        lastSent: '',
        timer: null,
        get hasValue() { return this.value.length > 0; },
        init() {
            const initial = String($wire.get('{{ $model }}') ?? '');
            this.value = initial;
            this.lastSent = initial.trim();
            $watch('$wire.{{ $model }}', val => {
                const incoming = String(val ?? '');
                if (incoming !== this.lastSent && incoming !== this.value.trim()) {
                    clearTimeout(this.timer);
                    this.value = incoming;
                    this.lastSent = incoming.trim();
                }
            });
        },
        sync() {
            const next = this.value.trim();
            if (next === this.lastSent) return;
            this.lastSent = next;
            $wire.set('{{ $model }}', next);
        },
        onInput() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.sync(), {{ $debounceMs }});
        },
        flush() {
            clearTimeout(this.timer);
            this.sync();
        },
        clear() {
            clearTimeout(this.timer);
            this.value = '';
            const current = String($wire.get('{{ $model }}') ?? '').trim();
            if (this.lastSent !== '' || current !== '') {
                this.lastSent = '';
                $wire.set('{{ $model }}', '');
            }
            this.$refs.searchInput.focus();
        },
        @else
        hasValue: {{ $resolvedValue ? 'true' : 'false' }},
        init() {
            this.hasValue = !!$refs.searchInput.value;
        },
        clear() {
            @if($resolvedClearUrl)
                window.location.href = '{{ $resolvedClearUrl }}';
            @else
                $refs.searchInput.value = '';
                this.hasValue = false;
                $refs.searchInput.form?.submit();
            @endif
        },
        @endif
    }">

    <!-- Search Icon -->
    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-surface-500">
        <i class="fas fa-search text-xs" aria-hidden="true"></i>
    </div>

    <!-- Input Field -->
    <input type="text"
        x-ref="searchInput"
        id="{{ $resolvedId }}"
        @if($xModel)
            x-model="{{ $xModel }}"
        @elseif($model)
            x-model="value"
            @input="onInput()"
            @keydown.enter.prevent="flush()"
            data-search-model="{{ $model }}"
            data-search-debounce="{{ $debounce }}"
        @else
            name="{{ $name }}"
            value="{{ $resolvedValue }}"
            @input="hasValue = !!$event.target.value"
        @endif
        placeholder="{{ $placeholder }}"
        @if($label) aria-label="{{ $label }}" @endif
        @if($maxlength) maxlength="{{ $maxlength }}" @endif
        class="w-full pl-10 pr-16 py-2.5 bg-white border border-surface-300 rounded-xl text-xs sm:text-sm text-surface-800 placeholder-surface-400 focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-600 transition shadow-2xs">

    <!-- Right-side Actions: Clear Button / Keyboard Shortcut Hint -->
    <div class="absolute inset-y-0 right-0 pr-3 flex items-center gap-1.5">
        <!-- Clear Action (Visible when input has value) -->
        <button type="button"
            x-show="hasValue"
            x-cloak
            @click="clear()"
            class="text-surface-500 hover:text-danger transition p-1 cursor-pointer"
            aria-label="Hapus pencarian"
            title="Hapus pencarian">
            <i class="fas fa-times-circle text-sm" aria-hidden="true"></i>
        </button>

        @if($shortcut)
            <!-- Shortcut Badge (Visible when empty) -->
            <span x-show="!hasValue"
                @click="$refs.searchInput.focus()"
                class="hidden sm:inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium text-surface-500 bg-surface-100 border border-surface-200 rounded shadow-2xs cursor-pointer select-none"
                title="Tekan tombol '{{ $shortcut }}' untuk mencari">
                {{ $shortcut }}
            </span>
        @endif
    </div>
</div>
