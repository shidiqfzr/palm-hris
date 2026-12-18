{{--
    Dialog aksi Master Data (tambah, ubah, aktifkan/nonaktifkan, hapus), dibangun di atas cangkang x-admin.modal.
    Dibuka lewat event window "master-action" dengan payload:
    { title, description, url, method, submit, tone: 'primary'|'danger', fields: [{ name, label, type, value, required, options }] }
    Formulir dikirim biasa (POST + @method) agar aturan server menjadi satu-satunya sumber kebenaran.
--}}
<div x-data="{
        show: false,
        submitting: false,
        action: null,
        open(detail) {
            this.action = detail;
            this.submitting = false;
            this.show = true;
        },
        close() {
            if (!this.submitting) this.show = false;
        }
    }"
    @master-action.window="open($event.detail)">

    <x-admin.modal open="show" close="close()" busy="submitting" form size="lg"
        tone-expression="action ? action.tone : 'primary'" icon="fas fa-pen-to-square"
        icon-expression="action && action.tone === 'danger' ? 'fas fa-triangle-exclamation' : 'fas fa-pen-to-square'"
        title-id="master-action-title" ::action="action ? action.url : ''" @submit="submitting = true">
        <x-slot:heading><span x-text="action ? action.title : ''"></span></x-slot:heading>
        <x-slot:subheading><span x-text="action ? action.description : ''"></span></x-slot:subheading>

        <input type="hidden" name="_method" :value="action ? action.method : 'POST'">

        <template x-for="field in (action ? action.fields : [])" :key="field.name">
            <div>
                <template x-if="field.type === 'hidden'">
                    <input type="hidden" :name="field.name" :value="field.value">
                </template>

                <template x-if="field.type === 'text' || field.type === 'number'">
                    <div>
                        <label class="block text-xs font-bold text-surface-700 mb-1.5">
                            <span x-text="field.label"></span>
                            <span x-show="field.required" class="text-danger-700" aria-hidden="true">*</span>
                        </label>
                        <input :type="field.type" :name="field.name" :value="field.value" :required="field.required"
                            class="w-full px-3.5 py-2.5 bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition">
                    </div>
                </template>

                <template x-if="field.type === 'select'">
                    <div x-data="{
                            selectOpen: false,
                            selectValue: String(field.value ?? ''),
                            selectIdx: 0,
                            selectStyle: '',
                            init() {
                                this.$watch('field.value', val => {
                                    this.selectValue = String(val ?? '');
                                });
                            },
                            get selectLabel() {
                                const opts = field.options || [];
                                const found = opts.find(o => String(o.value) === String(this.selectValue));
                                return found ? found.label : (opts[0]?.label ?? '-- Pilih --');
                            },
                            positionSelect() {
                                const rect = this.$refs.selectTrigger.getBoundingClientRect();
                                const height = this.$refs.selectPanel.offsetHeight || 220;
                                const panelWidth = Math.min(Math.max(rect.width, 220), window.innerWidth - 16);
                                const left = Math.max(8, Math.min(rect.left, window.innerWidth - panelWidth - 8));
                                const below = window.innerHeight - rect.bottom - 8;
                                const opensUp = below < height && rect.top - 8 > below;
                                const pos = opensUp
                                    ? `bottom:${window.innerHeight - rect.top + 4}px`
                                    : `top:${rect.bottom + 4}px`;
                                this.selectStyle = `left:${left}px;min-width:${rect.width}px;max-width:${Math.min(Math.max(rect.width, 320), window.innerWidth - 16)}px;${pos}`;
                            },
                            openSelect(preferred = null) {
                                const opts = field.options || [];
                                if (!opts.length) return;
                                const idx = opts.findIndex(o => String(o.value) === String(this.selectValue));
                                this.selectIdx = preferred !== null ? preferred : (idx >= 0 ? idx : 0);
                                this.selectOpen = true;
                                this.selectStyle = 'visibility:hidden';
                                this.$nextTick(() => this.positionSelect());
                            },
                            closeSelect(returnFocus = false) {
                                this.selectOpen = false;
                                if (returnFocus) this.$nextTick(() => this.$refs.selectTrigger?.focus());
                            },
                            chooseSelect(val) {
                                this.selectValue = String(val ?? '');
                                field.value = this.selectValue;
                                this.closeSelect(true);
                            },
                            moveSelect(step) {
                                const opts = field.options || [];
                                if (!opts.length) return;
                                this.selectIdx = (this.selectIdx + step + opts.length) % opts.length;
                            }
                        }"
                        @keydown.escape="if (selectOpen) { $event.stopPropagation(); closeSelect(true); }"
                        @click.outside="if (selectOpen) closeSelect()"
                        @scroll.window.capture="if (selectOpen && $event.target !== $refs.selectList) closeSelect()"
                        @resize.window="if (selectOpen) positionSelect()">
                        <label class="block text-xs font-bold text-surface-700 mb-1.5">
                            <span x-text="field.label"></span>
                            <span x-show="field.required" class="text-danger-700" aria-hidden="true">*</span>
                        </label>
                        <select :name="field.name" :required="field.required" x-model="selectValue" tabindex="-1" aria-hidden="true" class="sr-only">
                            <template x-for="option in field.options" :key="option.value">
                                <option :value="option.value" :selected="option.value === selectValue" x-text="option.label"></option>
                            </template>
                        </select>
                        <div class="relative">
                            <button type="button"
                                x-ref="selectTrigger"
                                role="combobox"
                                aria-haspopup="listbox"
                                :aria-label="field.label"
                                :aria-expanded="selectOpen.toString()"
                                @click="selectOpen ? closeSelect() : openSelect()"
                                @keydown.arrow-down.prevent="selectOpen ? moveSelect(1) : openSelect()"
                                @keydown.arrow-up.prevent="selectOpen ? moveSelect(-1) : openSelect((field.options || []).length - 1)"
                                @keydown.enter.prevent="selectOpen && (field.options || [])[selectIdx] ? chooseSelect((field.options || [])[selectIdx].value) : openSelect()"
                                @keydown.space.prevent="selectOpen && (field.options || [])[selectIdx] ? chooseSelect((field.options || [])[selectIdx].value) : openSelect()"
                                @keydown.tab="if (selectOpen) closeSelect()"
                                class="w-full text-left px-3.5 pr-8 py-2.5 bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition cursor-pointer truncate"
                                :class="selectOpen ? 'bg-white border-primary-500 ring-2 ring-primary-500/30' : ''">
                                <span class="block truncate" x-text="selectLabel"></span>
                            </button>
                            <div class="pointer-events-none absolute inset-y-0 right-0 pr-3 flex items-center text-surface-500">
                                <i class="fas fa-chevron-down text-[10px] transition-transform duration-150" :class="selectOpen ? 'rotate-180 text-primary-600' : ''" aria-hidden="true"></i>
                            </div>
                            <div x-show="selectOpen"
                                x-cloak
                                x-ref="selectPanel"
                                :style="selectStyle"
                                x-transition:enter="transition ease-out duration-100"
                                x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                x-transition:leave="transition ease-in duration-75"
                                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                x-transition:leave-end="opacity-0 -translate-y-1 scale-95"
                                class="fixed z-50 rounded-xl bg-white border border-surface-200 shadow-xl ring-1 ring-surface-900/5 overflow-hidden">
                                <ul x-ref="selectList" role="listbox" :aria-label="field.label" class="max-h-60 overflow-y-auto py-1 scrollbar-soft divide-y divide-surface-50">
                                    <template x-for="(option, idx) in (field.options || [])" :key="option.value">
                                        <li role="option"
                                            :aria-selected="(String(selectValue) === String(option.value)).toString()"
                                            @click="chooseSelect(option.value)"
                                            @mouseenter="selectIdx = idx"
                                            class="px-3.5 py-2 text-xs sm:text-sm cursor-pointer transition flex items-center justify-between gap-2"
                                            :class="String(selectValue) === String(option.value)
                                                ? 'bg-primary-100/70 text-primary-900 font-semibold'
                                                : (selectIdx === idx
                                                    ? 'bg-primary-50 text-primary-800 font-medium'
                                                    : 'text-surface-700 hover:bg-primary-50 hover:text-primary-800')">
                                            <span class="truncate" x-text="option.label"></span>
                                            <i x-show="String(selectValue) === String(option.value)" class="fas fa-check text-primary-600 text-[10px] shrink-0" aria-hidden="true"></i>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="field.type === 'textarea'">
                    <div>
                        <label class="block text-xs font-bold text-surface-700 mb-1.5">
                            <span x-text="field.label"></span>
                            <span x-show="field.required" class="text-danger-700" aria-hidden="true">*</span>
                        </label>
                        <textarea :name="field.name" rows="3" :required="field.required" :minlength="field.required ? 10 : null"
                            :placeholder="field.placeholder || ''"
                            class="w-full px-3.5 py-2.5 bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition" x-text="field.value"></textarea>
                    </div>
                </template>
            </div>
        </template>

        <x-slot:footer>
            <x-admin.button type="submit" variant="primary" x-show="!(action && action.tone === 'danger')" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Memproses…' : (action ? action.submit : 'Simpan')"></span>
            </x-admin.button>
            <x-admin.button type="submit" variant="danger" x-show="action && action.tone === 'danger'" x-cloak x-bind:disabled="submitting">
                <span x-text="submitting ? 'Memproses…' : (action ? action.submit : 'Simpan')"></span>
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
