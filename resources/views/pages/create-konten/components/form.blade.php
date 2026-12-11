<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <button
                type="button"
                @click="openWorksheet()"
                class="mb-1 inline-flex items-center gap-1.5 text-xs font-medium transition-colors"
                :class="darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#64748B] hover:text-[#17212B]'"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                <span>CreativeDesk / Create Konten / <span x-text="form.mode === 'edit' ? 'Edit ' + form.code : 'Buat Konten'"></span></span>
            </button>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl" x-text="form.mode === 'edit' ? 'Edit Konten ' + form.code : 'Buat Konten Baru'"></h1>
                <span
                    class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium"
                    :class="darkMode ? 'bg-[#1D2835] text-[#93C5FD]' : 'bg-[#EFF6FF] text-[#1D4ED8]'"
                    x-text="form.type"
                ></span>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                @click="openWorksheet()"
                class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                :class="darkMode ? 'border-field-line bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#334155] hover:bg-[#F8FAFC]'"
            >
                Batal
            </button>
            <button
                type="button"
                @click="submitForm()"
                :disabled="saving"
                class="inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white shadow-xs transition-colors hover:bg-[#324B6B] disabled:opacity-60"
            >
                <svg x-show="saving" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"/></svg>
                <span x-text="saving ? 'Menyimpan...' : (form.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Konten')"></span>
            </button>
        </div>
    </div>

    {{-- Submit Error Banner --}}
    <div
        x-show="formSubmitError"
        x-cloak
        role="alert"
        class="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm"
        :class="darkMode ? 'border-[#7F1D1D] bg-[#2B1418] text-[#FCA5A5]' : 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]'"
    >
        <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span x-text="formSubmitError"></span>
    </div>

    {{-- 2-Column Editorial Layout --}}
    <div class="grid grid-cols-1 items-start gap-x-6 gap-y-5 lg:grid-cols-[minmax(0,1fr)_300px]">
        {{-- Left Editorial Sheet --}}
        <div class="space-y-5 lg:col-start-1 lg:row-start-1">
            {{-- Section 0 (Edit Mode Only): Kontrol Produksi & Penugasan (6-tile grid matching Detail Konten) --}}
            <section
                x-show="form.mode === 'edit'"
                x-cloak
                class="rounded-2xl border p-5"
                :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
            >
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold">Kontrol produksi &amp; penugasan</h2>
                        <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                            Klik Ubah pada kotak di bawah untuk memperbarui penugasan, deadline, status, atau link hasil.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {{-- Tile 1: Editor & Divisi --}}
                    <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'form-editor') openMenu = null">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] text-tile-label">PIC Produksi &amp; Divisi</p>
                            <button
                                type="button"
                                @click="toggleMenu('form-editor')"
                                :aria-expanded="openMenu === 'form-editor'"
                                aria-haspopup="listbox"
                                aria-label="Pilih PIC Produksi pada Edit Konten"
                                class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors"
                                :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                            >
                                <span>Ubah</span>
                                <svg class="size-3 transition-transform duration-150" :class="openMenu === 'form-editor' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                        </div>
                        <p class="mt-1 truncate text-sm font-medium" x-text="editorObj(form.editor_account_id)?.fullname ?? 'Belum ditugaskan'"></p>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                            <template x-if="editorObj(form.editor_account_id)">
                                <span
                                    class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                    :class="divisionBadgeClass(editorObj(form.editor_account_id)?.division_name)"
                                    x-text="editorObj(form.editor_account_id)?.division_name ?? 'Tanpa Divisi'"
                                ></span>
                            </template>
                            <template x-if="editorObj(form.editor_account_id)?.active === false">
                                <span class="text-[10px] font-semibold text-[#DC2626]">· Nonaktif</span>
                            </template>
                            <template x-if="!editorObj(form.editor_account_id)">
                                <span class="text-xs text-tile-sub">Belum ada divisi</span>
                            </template>
                        </div>

                        <div
                            x-show="openMenu === 'form-editor'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top-left"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-2 w-64 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)] max-sm:w-full"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            role="listbox"
                            aria-label="Daftar Kandidat PIC Produksi"
                        >
                            <template x-if="editorCandidatesLoading">
                                <p class="px-2.5 py-3 text-center text-xs text-tile-sub">
                                    Memuat kandidat PIC Produksi...
                                </p>
                            </template>
                            <template x-if="!editorCandidatesLoading && editorCandidatesError">
                                <div class="px-2.5 py-3 text-center text-xs text-[#DC2626]">
                                    <p x-text="editorCandidatesError"></p>
                                    <button
                                        type="button"
                                        @click="loadEditorCandidates()"
                                        class="mt-1.5 rounded-md border border-[#FCA5A5] px-2 py-0.5 text-[11px] font-semibold"
                                    >
                                        Coba lagi
                                    </button>
                                </div>
                            </template>
                            <template x-if="!editorCandidatesLoading && !editorCandidatesError && editorCandidates.length === 0">
                                <p class="px-2.5 py-3 text-center text-xs text-tile-sub">
                                    Tidak ada kandidat PIC Produksi yang tersedia
                                </p>
                            </template>
                            <div x-show="!editorCandidatesLoading && !editorCandidatesError && editorCandidates.length > 0" class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                <template x-for="ed in editorCandidates" :key="ed.id">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="form.editor_account_id === ed.id"
                                        @click="selectFormField('editor_account_id', ed.id)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="form.editor_account_id === ed.id
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="form.editor_account_id === ed.id" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px]" x-text="ed.fullname"></span>
                                        <span
                                            class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-[10px] font-semibold"
                                            :class="divisionBadgeClass(ed.division_name)"
                                            x-text="ed.division_name ?? 'Tanpa Divisi'"
                                        ></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Tile 2: Deadline (WIB) (Animated Mini Calendar Popover) --}}
                    <div
                        class="relative rounded-xl border bg-tile p-3"
                        :class="formErrors.upload_date ? 'border-[#DC2626]' : 'border-tile-line'"
                        @click.outside="if (openMenu === 'form-edit-deadline') openMenu = null"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] text-tile-label">Deadline (WIB)</p>
                            <button
                                id="ck-edit-deadline-input"
                                type="button"
                                @click="openDeadlinePicker('form-edit-deadline')"
                                :aria-expanded="openMenu === 'form-edit-deadline'"
                                aria-haspopup="dialog"
                                aria-label="Pilih tanggal deadline pada Edit Konten"
                                class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors"
                                :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                            >
                                <span x-text="form.upload_date ? 'Ubah' : 'Tetapkan'"></span>
                                <svg class="size-3 transition-transform duration-150" :class="openMenu === 'form-edit-deadline' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                        </div>
                        <p class="mt-1 text-sm font-medium" x-text="readableDate(form.upload_date)"></p>
                        <p
                            class="mt-0.5 text-xs"
                            :class="formErrors.upload_date ? 'text-[#DC2626]' : 'text-tile-sub'"
                            x-text="formErrors.upload_date || (!form.original_upload_date ? (form.upload_date ? 'Penetapan pertama (tanpa alasan)' : 'Belum ditetapkan') : (formDeadlineUnchanged ? 'Tanggal sama · tidak ada perubahan baru' : 'Perubahan memerlukan alasan'))"
                        ></p>

                        <div
                            x-show="openMenu === 'form-edit-deadline'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top-left"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-2 w-[280px] max-w-[90vw] overflow-hidden rounded-[10px] border border-tile-line shadow-[0_12px_32px_rgba(23,33,43,0.16)] max-sm:w-full max-sm:max-w-none"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                        >
                            <div class="p-3">
                                <div class="mb-2.5 flex items-center justify-between">
                                    <button
                                        type="button"
                                        @click="shiftCalendarMonth(-1)"
                                        aria-label="Bulan sebelumnya"
                                        class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                        :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                    >
                                        <x-icon name="chevron-left" class="size-4" />
                                    </button>
                                    <span class="text-xs font-semibold" x-text="calendarMonthLabel"></span>
                                    <button
                                        type="button"
                                        @click="shiftCalendarMonth(1)"
                                        aria-label="Bulan berikutnya"
                                        class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                        :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                    >
                                        <x-icon name="chevron-right" class="size-4" />
                                    </button>
                                </div>

                                <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-medium text-tile-sub">
                                    <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                                </div>

                                <div class="grid grid-cols-7 gap-0.5 text-center text-xs tabular-nums">
                                    <template x-for="blank in calendarLeadingBlanks" :key="'eb-' + blank">
                                        <span></span>
                                    </template>
                                    <template x-for="cell in calendarDays" :key="'ed-' + cell.iso">
                                        <button
                                            type="button"
                                            @click="pickFormDeadline(cell.iso)"
                                            class="inline-flex h-7 items-center justify-center rounded-md text-xs transition-colors"
                                            :class="form.upload_date === cell.iso
                                                ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22] font-bold' : 'bg-[#3D5A80] text-white font-bold')
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                            x-text="cell.day"
                                        ></button>
                                    </template>
                                </div>
                            </div>

                            <div class="flex items-center justify-between border-t border-tile-line bg-tile px-3 py-2 text-[11px]">
                                <span class="text-tile-sub">Zona waktu WIB</span>
                                <button
                                    type="button"
                                    x-show="!form.original_upload_date && form.upload_date"
                                    @click="pickFormDeadline('')"
                                    class="font-semibold text-[#DC2626] hover:underline"
                                >
                                    Kosongkan
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Tile 3: Status Produksi --}}
                    <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'form-production-status') openMenu = null">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] text-tile-label">Status Produksi</p>
                            <button
                                type="button"
                                @click="toggleMenu('form-production-status')"
                                :aria-expanded="openMenu === 'form-production-status'"
                                aria-haspopup="listbox"
                                aria-label="Pilih Status Produksi pada Edit Konten"
                                class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors"
                                :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                            >
                                <span>Ubah</span>
                                <svg class="size-3 transition-transform duration-150" :class="openMenu === 'form-production-status' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                        </div>
                        <p class="mt-1 text-sm font-medium" x-text="productionStatusObj(form.production_status).label"></p>
                        <div class="mt-1.5 flex items-center gap-1" aria-hidden="true">
                            <template x-for="dot in 7" :key="'fst-' + dot">
                                <span
                                    class="size-1.5 rounded-full"
                                    :class="dot <= productionStatusObj(form.production_status).stage
                                        ? (productionStatusObj(form.production_status).semantic === 'danger' ? 'bg-[#DC2626]' : 'bg-[#3D5A80]')
                                        : (darkMode ? 'bg-[#334155]' : 'bg-[#CBD5E1]')"
                                ></span>
                            </template>
                        </div>
                        {{-- Tanggal tayang wajib saat Posted (Mini Calendar Popover, sama dengan Deadline) --}}
                        <div
                            x-show="formNeedsPublishedDate"
                            x-cloak
                            class="relative mt-2.5"
                            @click.outside="if (openMenu === 'form-published-date') openMenu = null"
                        >
                            <p class="mb-1 text-[11px] text-tile-label">Tanggal tayang (WIB) <span class="text-[#DC2626]">*</span></p>
                            <button
                                id="ck-edit-published-date"
                                type="button"
                                @click="openPublishedDatePicker()"
                                :aria-expanded="openMenu === 'form-published-date'"
                                aria-haspopup="dialog"
                                aria-label="Pilih tanggal tayang"
                                class="flex h-9 w-full items-center justify-between gap-2 rounded-lg border px-2.5 text-left text-[13px] transition-colors focus:border-[#3D5A80] focus:outline-none"
                                :class="[
                                    darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                    openMenu === 'form-published-date' ? 'border-[#3D5A80]' : '',
                                    formErrors.published_date ? 'border-[#DC2626]' : ''
                                ]"
                            >
                                <span class="inline-flex min-w-0 items-center gap-2">
                                    <x-icon name="calendar" class="size-4 shrink-0 text-tile-sub" />
                                    <span class="truncate" :class="!form.published_date ? 'text-tile-sub' : ''" x-text="form.published_date ? readableDate(form.published_date) : 'Pilih tanggal tayang'"></span>
                                </span>
                                <x-icon name="chevron-down" class="size-4 shrink-0 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-published-date' ? 'rotate-180' : ''" />
                            </button>

                            <div
                                x-show="openMenu === 'form-published-date'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top-left"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-1.5 w-[280px] max-w-[90vw] overflow-hidden rounded-[10px] border border-tile-line shadow-[0_12px_32px_rgba(23,33,43,0.16)] max-sm:w-full max-sm:max-w-none"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            >
                                <div class="p-3">
                                    <div class="mb-2.5 flex items-center justify-between">
                                        <button
                                            type="button"
                                            @click="shiftCalendarMonth(-1)"
                                            aria-label="Bulan sebelumnya"
                                            class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                            :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                        >
                                            <x-icon name="chevron-left" class="size-4" />
                                        </button>
                                        <span class="text-xs font-semibold" x-text="calendarMonthLabel"></span>
                                        <button
                                            type="button"
                                            @click="shiftCalendarMonth(1)"
                                            aria-label="Bulan berikutnya"
                                            class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                            :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                        >
                                            <x-icon name="chevron-right" class="size-4" />
                                        </button>
                                    </div>

                                    <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-medium text-tile-sub">
                                        <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                                    </div>

                                    <div class="grid grid-cols-7 gap-0.5 text-center text-xs tabular-nums">
                                        <template x-for="blank in calendarLeadingBlanks" :key="'pb-' + blank">
                                            <span></span>
                                        </template>
                                        <template x-for="cell in calendarDays" :key="'pd-' + cell.iso">
                                            <button
                                                type="button"
                                                @click="pickPublishedDate(cell.iso)"
                                                :disabled="cell.iso > publishedDateMax"
                                                class="inline-flex h-7 items-center justify-center rounded-md text-xs transition-colors disabled:cursor-not-allowed disabled:opacity-35"
                                                :class="form.published_date === cell.iso
                                                    ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22] font-bold' : 'bg-[#3D5A80] text-white font-bold')
                                                    : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                                x-text="cell.day"
                                            ></button>
                                        </template>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between border-t border-tile-line bg-tile px-3 py-2 text-[11px]">
                                    <span class="text-tile-sub">Zona waktu WIB · maks. hari ini</span>
                                    <button
                                        type="button"
                                        @click="pickPublishedDate(publishedDateMax)"
                                        class="font-semibold hover:underline"
                                        :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'"
                                    >
                                        Hari ini
                                    </button>
                                </div>
                            </div>

                            <p x-show="!formErrors.published_date" class="mt-1 text-[11px] text-tile-sub">Otomatis hari ini saat status diubah ke Posted. Bisa diubah.</p>
                            <p x-show="formErrors.published_date" x-cloak class="mt-1 text-[11px] text-[#DC2626]" x-text="formErrors.published_date"></p>
                        </div>

                        <div
                            x-show="openMenu === 'form-production-status'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top-left"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-2 w-full min-w-[220px] rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            role="listbox"
                            aria-label="Daftar Status Produksi"
                        >
                            <div class="space-y-0.5">
                                <template x-for="st in options.productionStatuses" :key="st.id">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="form.production_status === st.id"
                                        @click="selectFormField('production_status', st.id)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="form.production_status === st.id
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="form.production_status === st.id" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px]" x-text="st.label"></span>
                                        <span class="inline-flex items-center gap-0.5" aria-hidden="true">
                                            <template x-for="dot in 7" :key="dot">
                                                <span
                                                    class="size-1.5 rounded-full"
                                                    :class="dot <= st.stage
                                                        ? (st.semantic === 'danger' ? 'bg-[#DC2626]' : 'bg-[#3D5A80]')
                                                        : (darkMode ? 'bg-[#334155]' : 'bg-[#CBD5E1]')"
                                                ></span>
                                            </template>
                                        </span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Tile 4: Talent (Model / On-Camera) dan Status Talent, semua tipe konten --}}
                    <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'form-edit-talent') openMenu = null">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] text-tile-label">Talent (Model / On-Camera)</p>
                            <button
                                type="button"
                                @click="toggleMenu('form-edit-talent')"
                                :aria-expanded="openMenu === 'form-edit-talent'"
                                aria-haspopup="listbox"
                                aria-label="Pilih Talent pada Edit Konten"
                                class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors"
                                :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                            >
                                <span>Ubah</span>
                                <svg class="size-3 transition-transform duration-150" :class="openMenu === 'form-edit-talent' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                        </div>
                        <p class="mt-1 text-sm font-medium" x-text="optionLabel('talentNames', form.talent_name, 'Belum dipilih')"></p>
                        <p class="mt-0.5 text-xs text-tile-sub" x-text="'Status Talent: ' + optionLabel('talentStatuses', form.talent_status, 'Belum ditetapkan')"></p>

                        <div
                            x-show="openMenu === 'form-edit-talent'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top-left"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-2 w-60 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)] max-sm:w-full"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            role="listbox"
                            aria-label="Daftar Talent dan Status Talent Edit"
                        >
                            <div>
                            <p class="px-2 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-tile-label">Model / Talent</p>
                            <div class="space-y-0.5">
                                <button
                                    type="button"
                                    role="option"
                                    :aria-selected="!form.talent_name"
                                    @click="selectFormField('talent_name', null)"
                                    class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[6px] text-left transition-colors"
                                    :class="!form.talent_name ? 'bg-tile font-medium' : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                >
                                    <span class="flex size-4 items-center justify-center"><x-icon name="check" x-show="!form.talent_name" class="size-3.5" aria-hidden="true" /></span>
                                    <span class="truncate text-[13px]">Belum dipilih</span>
                                </button>
                                <template x-for="tl in options.talentNames" :key="tl.id">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="form.talent_name === tl.id"
                                        @click="selectFormField('talent_name', tl.id)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[6px] text-left transition-colors"
                                        :class="form.talent_name === tl.id ? 'bg-tile font-medium' : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center"><x-icon name="check" x-show="form.talent_name === tl.id" class="size-3.5" aria-hidden="true" /></span>
                                        <span class="truncate text-[13px]" x-text="tl.label"></span>
                                    </button>
                                </template>
                            </div>
                            </div>
                            <div class="mt-1.5 border-t border-tile-line pt-1.5">
                                <p class="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-tile-label">Status Talent</p>
                                <div class="space-y-0.5">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="!form.talent_status"
                                        @click="selectFormField('talent_status', null)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[6px] text-left transition-colors"
                                        :class="!form.talent_status ? 'bg-tile font-medium' : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center"><x-icon name="check" x-show="!form.talent_status" class="size-3.5" aria-hidden="true" /></span>
                                        <span class="truncate text-[13px]">Belum ditetapkan</span>
                                    </button>
                                    <template x-for="ts in options.talentStatuses" :key="ts.id">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="form.talent_status === ts.id"
                                            @click="selectFormField('talent_status', ts.id)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[6px] text-left transition-colors"
                                            :class="form.talent_status === ts.id ? 'bg-tile font-medium' : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center"><x-icon name="check" x-show="form.talent_status === ts.id" class="size-3.5" aria-hidden="true" /></span>
                                            <span class="truncate text-[13px]" x-text="ts.label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Tile 5: Prioritas (Read-only matching Detail Konten) --}}
                    <div class="rounded-xl border border-tile-line bg-tile p-3">
                        <p class="text-[11px] text-tile-label">Prioritas</p>
                        <p class="mt-1 text-sm font-medium" x-text="optionLabel('priorities', form.priority)"></p>
                    </div>

                    {{-- Tile 6: Link Hasil (1 kolom per konten) --}}
                    <div
                        class="rounded-xl border bg-tile p-3"
                        :class="formErrors.link ? 'border-[#DC2626]' : 'border-tile-line'"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <label for="ck-edit-link-input" class="text-[11px] text-tile-label">Link Hasil</label>
                            <a
                                x-show="form.link && !formErrors.link"
                                x-cloak
                                :href="form.link"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-[11px] font-semibold"
                                :class="darkMode ? 'text-[#8FB0D6] hover:underline' : 'text-[#3D5A80] hover:underline'"
                            >
                                Buka
                            </a>
                        </div>
                        <input
                            id="ck-edit-link-input"
                            type="url"
                            x-model="form.link"
                            @input="delete formErrors.link; formDirty = true"
                            placeholder="https://drive.google.com/..."
                            class="mt-1.5 h-8 w-full rounded-lg border px-2.5 text-xs outline-none transition-colors focus:border-[#3D5A80]"
                            :class="[
                                darkMode ? 'border-field-line bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]',
                                formErrors.link ? 'border-[#DC2626]' : ''
                            ]"
                        />
                        <p x-show="formErrors.link" x-cloak class="mt-1 text-[11px] text-[#DC2626]" x-text="formErrors.link"></p>
                    </div>
                </div>

                {{-- Alasan Perubahan Deadline (muncul smooth tepat di bawah 6 tile hanya saat deadline existing diubah) --}}
                <div
                    class="grid transition-[grid-template-rows,opacity,margin] duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
                    :class="formDeadlineRequiresReason ? 'mt-4 grid-rows-[1fr] opacity-100' : 'mt-0 grid-rows-[0fr] opacity-0 pointer-events-none'"
                    :aria-hidden="!formDeadlineRequiresReason"
                >
                    <div class="overflow-hidden">
                        <div
                            class="rounded-xl border bg-tile p-3.5 transition-transform duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
                            :class="[
                                formErrors.deadline_reason ? 'border-[#DC2626]' : 'border-tile-line',
                                formDeadlineRequiresReason ? 'translate-y-0' : '-translate-y-1.5'
                            ]"
                        >
                            <label for="ck-edit-deadline-reason" class="block text-xs font-semibold">
                                Alasan perubahan deadline <span class="text-[#DC2626]">*</span>
                            </label>
                            <p class="mt-0.5 text-[11px] text-tile-sub">
                                Mengubah deadline dari <strong x-text="readableDate(form.original_upload_date)"></strong> ke <strong x-text="readableDate(form.upload_date)"></strong> wajib disertai alasan untuk Riwayat Konten.
                            </p>
                            <textarea
                                id="ck-edit-deadline-reason"
                                rows="2"
                                :tabindex="formDeadlineRequiresReason ? 0 : -1"
                                x-model="form.deadline_reason"
                                @input="delete formErrors.deadline_reason; formDirty = true"
                                placeholder="Contoh: Menunggu revisi materi dari tim akademik atau penyesuaian jadwal studio."
                                class="mt-2 w-full rounded-lg border px-3 py-2 text-sm outline-none transition-colors focus:border-[#3D5A80]"
                                :class="[
                                    darkMode ? 'border-field-line bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]',
                                    formErrors.deadline_reason ? 'border-[#DC2626]' : ''
                                ]"
                            ></textarea>
                            <p x-show="formErrors.deadline_reason" x-cloak class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.deadline_reason"></p>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Section 1: Tipe & Metadata Dasar --}}
            <section
                class="rounded-2xl border p-5"
                :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
            >
                <div class="mb-4 flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                    <div>
                        <h2 class="text-sm font-semibold">Tipe &amp; metadata dasar</h2>
                        <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                            Kolom form menyesuaikan tipe konten yang dipilih.
                        </p>
                    </div>

                    {{-- Create Mode: Segmented Switcher --}}
                    <template x-if="form.mode === 'create'">
                        <div
                            class="inline-flex rounded-lg border p-0.5"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A]' : 'border-[#E2E8F0] bg-[#F8FAFC]'"
                            role="tablist"
                            aria-label="Pilih tipe konten"
                        >
                            <template x-for="typeOpt in ['Video', 'Carousel', 'Singlepost']" :key="typeOpt">
                                <button
                                    type="button"
                                    @click="switchFormType(typeOpt)"
                                    class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors"
                                    :class="form.type === typeOpt
                                        ? (darkMode ? 'bg-[#3D5A80] text-white' : 'bg-[#3D5A80] text-white shadow-xs')
                                        : (darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#475569] hover:text-[#0F172A]')"
                                    x-text="typeOpt"
                                ></button>
                            </template>
                        </div>
                    </template>

                    {{-- Edit Mode: Locked Type Badge --}}
                    <template x-if="form.mode === 'edit'">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium"
                            :class="darkMode ? 'border-[#2B3746] bg-[#0F141A] text-[#94A3B8]' : 'border-[#E2E8F0] bg-[#F8FAFC] text-[#475569]'"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <span>Tipe terkunci: <strong x-text="form.type"></strong></span>
                        </span>
                    </template>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {{-- Apps (Versi A Popover) --}}
                    <div class="relative" @click.outside="if (openMenu === 'form-app') openMenu = null">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Apps <span class="text-[#DC2626]">*</span>
                        </label>
                        <button
                            type="button"
                            @click="toggleMenu('form-app')"
                            :aria-expanded="openMenu === 'form-app'"
                            aria-haspopup="listbox"
                            aria-label="Pilih Apps"
                            class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-sm transition-colors focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                openMenu === 'form-app' ? 'border-[#3D5A80]' : '',
                                formErrors.app ? 'border-[#DC2626]' : ''
                            ]"
                        >
                            <span :class="!form.app ? 'text-tile-sub' : ''" x-text="form.app ? optionLabel('apps', form.app, 'Pilih Apps') : 'Pilih Apps'"></span>
                            <x-icon name="chevron-down" class="size-4 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-app' ? 'rotate-180' : ''" />
                        </button>

                        <div
                            x-show="openMenu === 'form-app'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-1.5 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            role="listbox"
                            aria-label="Daftar Apps"
                        >
                            <div class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                <template x-for="appOpt in options.apps" :key="appOpt.id">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="form.app === appOpt.id"
                                        @click="selectFormField('app', appOpt.id)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="form.app === appOpt.id
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="form.app === appOpt.id" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px]" x-text="appOpt.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <p x-show="formErrors.app" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.app"></p>
                    </div>

                    {{-- Prioritas (Versi A Popover) --}}
                    <div class="relative" @click.outside="if (openMenu === 'form-priority') openMenu = null">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Prioritas
                        </label>
                        <button
                            type="button"
                            @click="toggleMenu('form-priority')"
                            :aria-expanded="openMenu === 'form-priority'"
                            aria-haspopup="listbox"
                            aria-label="Pilih Prioritas"
                            class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-sm transition-colors focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                openMenu === 'form-priority' ? 'border-[#3D5A80]' : ''
                            ]"
                        >
                            <span x-text="optionLabel('priorities', form.priority)"></span>
                            <x-icon name="chevron-down" class="size-4 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-priority' ? 'rotate-180' : ''" />
                        </button>

                        <div
                            x-show="openMenu === 'form-priority'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-1.5 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                            role="listbox"
                            aria-label="Daftar Prioritas"
                        >
                            <div class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                <template x-for="prio in options.priorities" :key="prio.id">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="form.priority === prio.id"
                                        @click="selectFormField('priority', prio.id)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="form.priority === prio.id
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="form.priority === prio.id" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px]" x-text="prio.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Judul Konten --}}
                    <div class="sm:col-span-2">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Judul konten <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            type="text"
                            x-model="form.title"
                            @input="markDirty(); delete formErrors.title"
                            placeholder="Tulis judul konten yang jelas dan ringkas"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]',
                                formErrors.title ? 'border-[#DC2626]' : ''
                            ]"
                        />
                        <p x-show="formErrors.title" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.title"></p>
                    </div>

                    {{-- PIC Produksi (Create Mode only; wajib oleh backend, Edit Mode memakai tile Kontrol produksi) --}}
                    <div x-show="form.mode === 'create'" x-cloak class="sm:col-span-2">
                        <label for="form-create-pic" class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            PIC Produksi <span class="text-[#DC2626]">*</span>
                        </label>
                        <select
                            id="form-create-pic"
                            data-field="create-pic"
                            @change="selectFormField('editor_account_id', Number($event.target.value) || null); delete formErrors.editor_account_id"
                            :disabled="editorCandidatesLoading"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                formErrors.editor_account_id ? 'border-[#DC2626]' : ''
                            ]"
                        >
                            <option value="" :selected="form.editor_account_id === null" x-text="editorCandidatesLoading ? 'Memuat kandidat PIC...' : 'Pilih PIC Produksi'"></option>
                            <template x-for="ed in editorCandidates" :key="ed.id">
                                <option :value="ed.id" :selected="form.editor_account_id === ed.id" x-text="`${ed.fullname} · ${ed.division_name ?? 'Tanpa Divisi'}`"></option>
                            </template>
                        </select>
                        <p x-show="formErrors.editor_account_id" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.editor_account_id"></p>
                        <p x-show="!formErrors.editor_account_id && editorCandidatesError" class="mt-1 text-xs text-[#DC2626]" x-text="editorCandidatesError"></p>
                    </div>

                    {{-- Deadline (Animated Mini Calendar Popover matching Worksheet - Create Mode only; Edit Mode uses top Production Controls) --}}
                    <div x-show="form.mode === 'create'" class="relative" @click.outside="if (openMenu === 'form-deadline') openMenu = null">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Deadline (opsional, WIB)
                        </label>
                        <button
                            type="button"
                            @click="openDeadlinePicker()"
                            :aria-expanded="openMenu === 'form-deadline'"
                            aria-haspopup="dialog"
                            aria-label="Pilih tanggal deadline"
                            class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-sm transition-colors focus:border-[#3D5A80] focus:outline-none"
                            :class="[
                                darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                openMenu === 'form-deadline' ? 'border-[#3D5A80]' : '',
                                formErrors.upload_date ? 'border-[#DC2626]' : ''
                            ]"
                        >
                            <span class="inline-flex min-w-0 items-center gap-2">
                                <x-icon name="calendar" class="size-4 shrink-0 text-tile-sub" />
                                <span class="truncate" :class="!form.upload_date ? 'text-tile-sub' : ''" x-text="form.upload_date ? readableDate(form.upload_date) : 'Pilih tanggal deadline'"></span>
                            </span>
                            <x-icon name="chevron-down" class="size-4 shrink-0 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-deadline' ? 'rotate-180' : ''" />
                        </button>

                        <div
                            x-show="openMenu === 'form-deadline'"
                            x-cloak
                            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                            x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-100 origin-top-left"
                            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                            x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                            class="absolute left-0 z-40 mt-1.5 w-[280px] max-w-[90vw] overflow-hidden rounded-[10px] border border-tile-line shadow-[0_12px_32px_rgba(23,33,43,0.16)] max-sm:w-full max-sm:max-w-none"
                            :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                        >
                            <div class="p-3">
                                <div class="mb-2.5 flex items-center justify-between">
                                    <button
                                        type="button"
                                        @click="shiftCalendarMonth(-1)"
                                        aria-label="Bulan sebelumnya"
                                        class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                        :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                    >
                                        <x-icon name="chevron-left" class="size-4" />
                                    </button>
                                    <span class="text-xs font-semibold" x-text="calendarMonthLabel"></span>
                                    <button
                                        type="button"
                                        @click="shiftCalendarMonth(1)"
                                        aria-label="Bulan berikutnya"
                                        class="inline-grid size-7 place-items-center rounded-md text-tile-sub transition-colors"
                                        :class="darkMode ? 'hover:bg-[#1B232C] hover:text-[#E8EDF2]' : 'hover:bg-[#F5F7FA] hover:text-[#17212B]'"
                                    >
                                        <x-icon name="chevron-right" class="size-4" />
                                    </button>
                                </div>

                                <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-medium text-tile-sub">
                                    <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                                </div>

                                <div class="grid grid-cols-7 gap-0.5 text-center text-xs tabular-nums">
                                    <template x-for="blank in calendarLeadingBlanks" :key="'b-' + blank">
                                        <span></span>
                                    </template>
                                    <template x-for="cell in calendarDays" :key="cell.iso">
                                        <button
                                            type="button"
                                            @click="pickFormDeadline(cell.iso)"
                                            class="inline-flex h-7 items-center justify-center rounded-md text-xs transition-colors"
                                            :class="form.upload_date === cell.iso
                                                ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22] font-bold' : 'bg-[#3D5A80] text-white font-bold')
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                            x-text="cell.day"
                                        ></button>
                                    </template>
                                </div>
                            </div>

                            <div class="flex items-center justify-between border-t border-tile-line bg-tile px-3 py-2 text-[11px]">
                                <span class="text-tile-sub">Zona waktu WIB</span>
                                <button
                                    type="button"
                                    x-show="form.upload_date"
                                    @click="pickFormDeadline('')"
                                    class="font-semibold text-[#DC2626] hover:underline"
                                >
                                    Kosongkan
                                </button>
                            </div>
                        </div>

                        <p x-show="formErrors.upload_date" class="mt-1 text-xs text-[#DC2626]" x-text="formErrors.upload_date"></p>
                        <p x-show="!formErrors.upload_date" class="mt-1 text-[11px] text-tile-sub">
                            Boleh dikosongkan jika jadwal tayang belum ditetapkan.
                        </p>
                    </div>

                    {{-- Catatan produksi (Video/Singlepost) atau Tema Carousel (Carousel) --}}
                    <div x-show="form.type !== 'Carousel'">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Catatan produksi
                        </label>
                        <input
                            type="text"
                            x-model="form.notes"
                            @input="markDirty()"
                            placeholder="Arahan singkat untuk tim produksi"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                        />
                    </div>

                    <div x-show="form.type === 'Carousel'">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Tema Carousel
                        </label>
                        <input
                            type="text"
                            x-model="form.carousel.theme"
                            @input="markDirty()"
                            placeholder="Contoh: Edukasi fitur baru, Checklist mingguan"
                            class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                        />
                    </div>
                </div>
            </section>

            {{-- VIDEO ONLY SECTION --}}
            {{-- Talent dan Status Talent (semua tipe konten; Create Mode, Status Talent default kosong) --}}
            <section
                x-show="form.mode === 'create'"
                class="rounded-2xl border p-5"
                :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {{-- Talent (Versi A Popover) --}}
                        <div class="relative" @click.outside="if (openMenu === 'form-talent') openMenu = null">
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Talent (Model / On-Camera)
                            </label>
                            <button
                                type="button"
                                @click="toggleMenu('form-talent')"
                                :aria-expanded="openMenu === 'form-talent'"
                                aria-haspopup="listbox"
                                aria-label="Pilih Talent"
                                class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-sm transition-colors focus:border-[#3D5A80] focus:outline-none"
                                :class="[
                                    darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                    openMenu === 'form-talent' ? 'border-[#3D5A80]' : ''
                                ]"
                            >
                                <span :class="!form.talent_name ? 'text-tile-sub' : ''" x-text="optionLabel('talentNames', form.talent_name, 'Belum dipilih')"></span>
                                <x-icon name="chevron-down" class="size-4 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-talent' ? 'rotate-180' : ''" />
                            </button>

                            <div
                                x-show="openMenu === 'form-talent'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-1.5 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                role="listbox"
                                aria-label="Daftar Talent"
                            >
                                <div class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="!form.talent_name"
                                        @click="selectFormField('talent_name', '')"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="!form.talent_name
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="!form.talent_name" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px] text-tile-sub">Belum dipilih</span>
                                    </button>
                                    <template x-for="tal in options.talentNames" :key="tal.id">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="form.talent_name === tal.id"
                                            @click="selectFormField('talent_name', tal.id)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                            :class="form.talent_name === tal.id
                                                ? 'bg-tile font-medium'
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center">
                                                <x-icon name="check" x-show="form.talent_name === tal.id" class="size-3.5" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-[13px]" x-text="tal.label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- Status Talent (Versi A Popover) --}}
                        <div class="relative" @click.outside="if (openMenu === 'form-talent-status') openMenu = null">
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Status Talent
                            </label>
                            <button
                                type="button"
                                @click="toggleMenu('form-talent-status')"
                                :aria-expanded="openMenu === 'form-talent-status'"
                                aria-haspopup="listbox"
                                aria-label="Pilih Status Talent"
                                class="flex h-10 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-sm transition-colors focus:border-[#3D5A80] focus:outline-none"
                                :class="[
                                    darkMode ? 'border-field-line bg-field text-[#E8EDF2]' : 'border-field-line bg-field text-[#17212B]',
                                    openMenu === 'form-talent-status' ? 'border-[#3D5A80]' : ''
                                ]"
                            >
                                <span x-text="optionLabel('talentStatuses', form.talent_status, 'Belum ditetapkan')"></span>
                                <x-icon name="chevron-down" class="size-4 text-tile-sub transition-transform duration-150" ::class="openMenu === 'form-talent-status' ? 'rotate-180' : ''" />
                            </button>

                            <div
                                x-show="openMenu === 'form-talent-status'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-1.5 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                role="listbox"
                                aria-label="Daftar Status Talent"
                            >
                                <div class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="!form.talent_status"
                                        @click="selectFormField('talent_status', null)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                        :class="!form.talent_status
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="!form.talent_status" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px]">Belum ditetapkan</span>
                                    </button>
                                    <template x-for="ts in options.talentStatuses" :key="ts.id">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="form.talent_status === ts.id"
                                            @click="selectFormField('talent_status', ts.id)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                            :class="form.talent_status === ts.id
                                                ? 'bg-tile font-medium'
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center">
                                                <x-icon name="check" x-show="form.talent_status === ts.id" class="size-3.5" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-[13px]" x-text="ts.label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                </div>
            </section>

            <div x-show="form.type === 'Video'" class="space-y-5">
                {{-- Talent & Konsep (Create Mode only; Edit Mode moves Talent to top Production Controls and Concept into Naskah section) --}}
                <section
                    x-show="form.mode === 'create'"
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <h2 class="mb-4 text-sm font-semibold">Talent &amp; konsep Video</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Info awal / konsep singkat
                            </label>
                            <textarea
                                rows="2"
                                x-model="form.video.concept"
                                @input="markDirty()"
                                placeholder="Ringkas alur, angle kamera, atau target audiens video"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>

                {{-- Naskah & Tahapan Video --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-sm font-semibold">Naskah &amp; tahapan Video</h2>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                Pisahkan naskah, tautan footage, dan catatan editing per tahapan.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="addVideoStage()"
                            class="inline-flex h-8 shrink-0 items-center gap-1.5 self-start whitespace-nowrap rounded-lg border px-3 text-xs font-medium transition-colors active:scale-[0.97] sm:self-auto"
                            :class="darkMode ? 'border-field-line bg-[#161E27] text-[#E8EDF2] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFC]'"
                        >
                            <span>+ Tambah tahapan</span>
                        </button>
                    </div>

                    <div x-show="form.mode === 'edit'" class="mb-4 border-b border-tile-line pb-4">
                        <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                            Info awal / konsep singkat
                        </label>
                        <textarea
                            rows="2"
                            x-model="form.video.concept"
                            @input="markDirty()"
                            placeholder="Ringkas alur, angle kamera, atau target audiens video"
                            class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                        ></textarea>
                    </div>

                    <div class="space-y-4">
                        <template x-for="(stage, idx) in form.video.stages" :key="stage.id">
                            <div
                                :data-row-id="stage.id"
                                class="rounded-xl border border-tile-line bg-tile p-4 transition-all duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
                                :class="removingRowId === stage.id ? 'pointer-events-none -translate-y-1 scale-[0.97] opacity-0' : (recentRowId === stage.id ? 'ck-row-enter ring-2 ring-[#3D5A80]/35' : '')"
                            >
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-md text-xs font-semibold"
                                            :class="darkMode ? 'bg-[#1D2835] text-[#93C5FD]' : 'bg-[#EFF6FF] text-[#1D4ED8]'"
                                            x-text="idx + 1"
                                        ></span>
                                        <input
                                            type="text"
                                            x-model="stage.label"
                                            @input="markDirty()"
                                            class="h-7 rounded-md border border-field-line px-2 text-xs font-semibold focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'bg-field text-[#E8EDF2]' : 'bg-white text-[#17212B]'"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        x-show="form.video.stages.length > 1"
                                        :disabled="removingRowId === stage.id"
                                        @click="requestDeleteRow('stage', idx)"
                                        class="rounded-md px-2 py-1 text-xs font-medium text-[#DC2626] transition-colors hover:bg-[#FEF2F2] active:scale-[0.97] disabled:opacity-50"
                                        :class="darkMode ? 'hover:bg-[#2B1418]' : 'hover:bg-[#FEF2F2]'"
                                    >
                                        Hapus
                                    </button>
                                </div>

                                <div class="space-y-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Naskah / Voice Over
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="stage.script"
                                            @input="markDirty()"
                                            placeholder="Tulis dialog atau naskah untuk tahapan ini"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                                Link Footage / Aset
                                            </label>
                                            <input
                                                type="url"
                                                x-model="stage.footage_url"
                                                @input="markDirty(); stage.footage_status = stage.footage_url ? 'ready' : 'empty'"
                                                placeholder="https://drive.google.com/..."
                                                class="h-9 w-full rounded-lg border px-2.5 text-xs focus:border-[#3D5A80] focus:outline-none"
                                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                            />
                                            <div x-show="stage.footage_status === 'error'" class="mt-1 flex items-center gap-1.5 text-[11px] text-[#DC2626]">
                                                <span>Unggah file gagal. Periksa tautan atau unggah ulang.</span>
                                            </div>
                                            <div x-show="stage.footage_status === 'uploading'" class="mt-1.5">
                                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#E2E8F0]">
                                                    <div class="h-full bg-[#3D5A80]" :style="`width: ${stage.upload_progress || 40}%`"></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                                Catatan Editing
                                            </label>
                                            <input
                                                type="text"
                                                x-model="stage.editing_note"
                                                @input="markDirty()"
                                                placeholder="B-roll, teks layar, atau tempo cut"
                                                class="h-9 w-full rounded-lg border px-2.5 text-xs focus:border-[#3D5A80] focus:outline-none"
                                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>

                {{-- Caption Video: Vertikal (TikTok di atas, Instagram di bawah) --}}
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <h2 class="mb-4 text-sm font-semibold">Caption publikasi Video</h2>
                    <div class="space-y-4">
                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                    Caption TikTok
                                </label>
                                <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.video.caption_tiktok || '').length + ' karakter'"></span>
                            </div>
                            <textarea
                                rows="3"
                                x-model="form.video.caption_tiktok"
                                @input="markDirty()"
                                placeholder="Tulis caption ringkas dan hashtag untuk TikTok"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                    Caption Instagram
                                </label>
                                <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.video.caption_instagram || '').length + ' karakter'"></span>
                            </div>
                            <textarea
                                rows="3"
                                x-model="form.video.caption_instagram"
                                @input="markDirty()"
                                placeholder="Tulis caption lengkap dan CTA untuk Instagram Reels"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>
            </div>

            {{-- CAROUSEL ONLY SECTION --}}
            <div x-show="form.type === 'Carousel'" class="space-y-5">
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-sm font-semibold">Daftar Slide Carousel</h2>
                            <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                Susun teks dan arahan visual per slide.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="addCarouselSlide()"
                            class="inline-flex h-8 shrink-0 items-center gap-1.5 self-start whitespace-nowrap rounded-lg border px-3 text-xs font-medium transition-colors active:scale-[0.97] sm:self-auto"
                            :class="darkMode ? 'border-field-line bg-[#161E27] text-[#E8EDF2] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFC]'"
                        >
                            <span>+ Tambah slide</span>
                        </button>
                    </div>

                    <div class="space-y-3.5">
                        <template x-for="(slide, idx) in form.carousel.slides" :key="slide.id">
                            <div
                                :data-row-id="slide.id"
                                class="rounded-xl border border-tile-line bg-tile p-4 transition-all duration-200 ease-[cubic-bezier(0.16,1,0.3,1)]"
                                :class="removingRowId === slide.id ? 'pointer-events-none -translate-y-1 scale-[0.97] opacity-0' : (recentRowId === slide.id ? 'ck-row-enter ring-2 ring-[#3D5A80]/35' : '')"
                            >
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-md text-xs font-semibold"
                                            :class="darkMode ? 'bg-[#1D2835] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#6D28D9]'"
                                            x-text="idx + 1"
                                        ></span>
                                        <input
                                            type="text"
                                            x-model="slide.label"
                                            @input="markDirty()"
                                            class="h-7 rounded-md border border-field-line px-2 text-xs font-semibold focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'bg-field text-[#E8EDF2]' : 'bg-white text-[#17212B]'"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        x-show="form.carousel.slides.length > 1"
                                        :disabled="removingRowId === slide.id"
                                        @click="requestDeleteRow('slide', idx)"
                                        class="rounded-md px-2 py-1 text-xs font-medium text-[#DC2626] transition-colors active:scale-[0.97] disabled:opacity-50"
                                        :class="darkMode ? 'hover:bg-[#2B1418]' : 'hover:bg-[#FEF2F2]'"
                                    >
                                        Hapus
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Teks pada slide
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="slide.text"
                                            @input="markDirty()"
                                            placeholder="Headline atau poin utama pada slide ini"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-medium" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                            Arahan visual / desain
                                        </label>
                                        <textarea
                                            rows="2"
                                            x-model="slide.visual_note"
                                            @input="markDirty()"
                                            placeholder="Komposisi, ilustrasi, atau penekanan warna"
                                            class="w-full rounded-lg border p-2.5 text-sm focus:border-[#3D5A80] focus:outline-none"
                                            :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]'"
                                        ></textarea>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>

                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-sm font-semibold">Caption Instagram</label>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.carousel.caption_instagram || '').length + ' karakter'"></span>
                    </div>
                    <textarea
                        rows="3"
                        x-model="form.carousel.caption_instagram"
                        @input="markDirty()"
                        placeholder="Tulis caption Instagram untuk konten Carousel ini"
                        class="mt-2 w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                        :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                    ></textarea>
                </section>
            </div>

            {{-- SINGLEPOST ONLY SECTION --}}
            <div x-show="form.type === 'Singlepost'" class="space-y-5">
                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <h2 class="mb-1 text-sm font-semibold">Brief Singlepost</h2>
                    <p class="mb-4 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                        Struktur ringkas untuk satu visual statis tanpa tabel tahapan atau slide.
                    </p>

                    <div class="space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Sumber / Referensi materi
                            </label>
                            <input
                                type="text"
                                x-model="form.singlepost.reference"
                                @input="markDirty()"
                                placeholder="Tautan referensi, riset, atau catatan sumber"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Judul / Hook pada visual
                            </label>
                            <input
                                type="text"
                                x-model="form.singlepost.visual_hook"
                                @input="markDirty()"
                                placeholder="Kalimat utama yang tampil besar di gambar"
                                class="h-10 w-full rounded-lg border px-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Arahan Image
                            </label>
                            <textarea
                                rows="2"
                                x-model="form.singlepost.image_direction"
                                @input="markDirty()"
                                placeholder="Gaya visual, warna dominan, elemen grafis atau foto"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-medium" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                Isi &amp; CTA (teks di dalam gambar)
                            </label>
                            <textarea
                                rows="3"
                                x-model="form.singlepost.body_cta"
                                @input="markDirty()"
                                placeholder="Poin ringkas dan ajakan tindakan yang diletakkan pada gambar"
                                class="w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                                :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                            ></textarea>
                        </div>
                    </div>
                </section>

                <section
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-sm font-semibold">Caption Instagram</label>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#64748B]'" x-text="(form.singlepost.caption_instagram || '').length + ' karakter'"></span>
                    </div>
                    <textarea
                        rows="3"
                        x-model="form.singlepost.caption_instagram"
                        @input="markDirty()"
                        placeholder="Tulis caption Instagram untuk konten Singlepost ini"
                        class="mt-2 w-full rounded-lg border p-3 text-sm focus:border-[#3D5A80] focus:outline-none"
                        :class="darkMode ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-field text-[#17212B] placeholder:text-[#94A3B8]'"
                    ></textarea>
                </section>
            </div>

        </div>

        {{-- Right Sticky Rail: Resume Konten (Sesudah) --}}
        <aside
            class="rounded-2xl border p-5 lg:col-start-2 lg:row-start-1 lg:row-span-2 lg:sticky lg:top-6"
            :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
        >
            {{-- Header with 36x36 Type Icon Box --}}
            <div class="flex items-center gap-3">
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                    :class="form.type === 'Video'
                        ? (darkMode ? 'bg-[#17293D] text-[#60A5FA]' : 'bg-[#EFF6FF] text-[#2563EB]')
                        : form.type === 'Carousel'
                            ? (darkMode ? 'bg-[#261E3B] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#7C3AED]')
                            : (darkMode ? 'bg-[#122D2B] text-[#5EEAD4]' : 'bg-[#F0FDFA] text-[#3D5A80]')"
                >
                    <svg x-show="form.type === 'Video'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                    <svg x-show="form.type === 'Carousel'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                    <svg x-show="form.type === 'Singlepost'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-semibold leading-tight">Resume konten</p>
                    <p class="mt-0.5 truncate text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="form.mode === 'edit' ? 'Edit ' + form.code : 'Draft ' + form.type"></p>
                </div>
            </div>

            {{-- Title Preview --}}
            <p class="mt-4 line-clamp-2 text-sm font-medium" :class="form.title ? '' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')" x-text="form.title || 'Judul konten belum diisi'"></p>

            {{-- Key-Value Metadata --}}
            <dl class="mt-4 space-y-2.5 border-y py-3.5 text-xs" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Apps</dt>
                    <dd class="inline-flex items-center gap-1.5 font-medium">
                        <span class="h-2 w-2 rounded-full bg-[#3D5A80]"></span>
                        <span x-text="optionLabel('apps', form.app, 'Belum dipilih')"></span>
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Prioritas</dt>
                    <dd class="font-medium" x-text="optionLabel('priorities', form.priority)"></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Deadline</dt>
                    <dd class="text-right font-medium" x-text="readableDate(form.upload_date)"></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Talent</dt>
                    <dd class="font-medium" x-text="optionLabel('talentNames', form.talent_name, 'Belum dipilih')"></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Status Talent</dt>
                    <dd class="font-medium" x-text="optionLabel('talentStatuses', form.talent_status, 'Belum ditetapkan')"></dd>
                </div>
            </dl>

            {{-- Kelengkapan Progress & Checklist --}}
            <div class="mt-4">
                <div class="mb-2 flex items-center justify-between text-xs">
                    <span class="font-semibold">Kelengkapan</span>
                    <span class="font-semibold tabular-nums text-[#3D5A80]" x-text="formCompletion.percent + '%'"></span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full" :class="darkMode ? 'bg-[#1F2937]' : 'bg-[#EEF2F6]'">
                    <div
                        class="h-full rounded-full bg-[#3D5A80] transition-all duration-200"
                        :style="`width: ${formCompletion.percent}%`"
                    ></div>
                </div>

                <ul class="mt-3 space-y-2">
                    <template x-for="(check, idx) in formCompletion.items" :key="idx">
                        <li class="flex items-start gap-2 text-xs">
                            <svg x-show="check.status === 'ok'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#3D5A80]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            <svg x-show="check.status === 'pending'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#94A3B8]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>
                            <svg x-show="check.status === 'error'" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#DC2626]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <span
                                :class="check.status === 'error'
                                    ? 'text-[#DC2626]'
                                    : check.status === 'ok'
                                        ? (darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]')
                                        : (darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]')"
                                x-text="check.label"
                            ></span>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- Kerangka Naskah / Isi --}}
            <div class="mt-4 border-t pt-4" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                <p class="mb-2 text-xs font-semibold" x-text="form.type === 'Video' ? 'Kerangka naskah' : form.type === 'Carousel' ? 'Kerangka slide' : 'Ringkasan materi'"></p>

                <template x-if="form.type === 'Video'">
                    <ol class="space-y-1.5 text-xs">
                        <template x-for="(stage, idx) in form.video.stages" :key="stage.id">
                            <li class="flex items-center justify-between gap-2">
                                <span class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="(idx + 1) + '. ' + (stage.label || 'Tahapan')"></span>
                                <span
                                    class="shrink-0 text-[11px]"
                                    :class="stage.script ? 'text-[#3D5A80]' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')"
                                    x-text="stage.script ? 'Terisi' : 'Kosong'"
                                ></span>
                            </li>
                        </template>
                    </ol>
                </template>

                <template x-if="form.type === 'Carousel'">
                    <ol class="space-y-1.5 text-xs">
                        <template x-for="(slide, idx) in form.carousel.slides" :key="slide.id">
                            <li class="flex items-center justify-between gap-2">
                                <span class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="(idx + 1) + '. ' + (slide.label || 'Slide')"></span>
                                <span
                                    class="shrink-0 text-[11px]"
                                    :class="slide.text ? 'text-[#3D5A80]' : (darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]')"
                                    x-text="slide.text ? 'Terisi' : 'Kosong'"
                                ></span>
                            </li>
                        </template>
                    </ol>
                </template>

                <template x-if="form.type === 'Singlepost'">
                    <div class="space-y-1.5 text-xs">
                        <p class="truncate" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="form.singlepost.visual_hook || 'Hook visual belum diisi'"></p>
                        <p class="line-clamp-2 text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="form.singlepost.body_cta || 'Isi & CTA pada gambar belum diisi'"></p>
                    </div>
                </template>
            </div>
        </aside>

        {{-- Bottom Action Bar --}}
        <div
            class="flex flex-col-reverse gap-2 rounded-2xl border p-4 sm:flex-row sm:items-center sm:justify-between lg:col-start-1 lg:row-start-2"
            :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
        >
            <p class="text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                Pastikan kolom wajib Apps, Judul konten, dan PIC Produksi sudah terisi sebelum menyimpan.
            </p>
            <div class="flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="openWorksheet()"
                    class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                    :class="darkMode ? 'border-field-line bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="submitForm()"
                    :disabled="saving"
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white transition-colors hover:bg-[#324B6B] disabled:opacity-60"
                    x-text="saving ? 'Menyimpan...' : (form.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Konten')"
                ></button>
            </div>
        </div>
    </div>

    {{-- Dialog: Konfirmasi Tutup Tanpa Menyimpan --}}
    <div
        x-show="confirmLeaveOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click.self="confirmLeaveOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
    >
        <div
            x-show="confirmLeaveOpen"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-1"
            class="w-full max-w-sm rounded-2xl border p-5 shadow-[0_20px_50px_rgba(15,23,42,0.22)]"
            :class="darkMode ? 'border-tile-line bg-[#141B23] text-[#E8EDF2]' : 'border-tile-line bg-white text-[#17212B]'"
        >
            <h3 class="text-base font-semibold">Tutup tanpa menyimpan?</h3>
            <p class="mt-1.5 text-xs leading-relaxed" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                Perubahan pada form ini belum disimpan dan akan hilang jika Anda kembali ke Worksheet.
            </p>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="confirmLeaveOpen = false"
                    class="inline-flex h-9 items-center rounded-lg border px-3.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                    :class="darkMode ? 'border-field-line bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Lanjutkan edit
                </button>
                <button
                    type="button"
                    @click="openWorksheet(true)"
                    class="inline-flex h-9 items-center rounded-lg bg-[#DC2626] px-3.5 text-xs font-medium text-white transition-all duration-150 hover:bg-[#B91C1C] active:scale-[0.98]"
                >
                    Buang perubahan
                </button>
            </div>
        </div>
    </div>

    {{-- Dialog: Konfirmasi Hapus Baris --}}
    <div
        x-show="pendingRowDelete !== null"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click.self="pendingRowDelete = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
    >
        <div
            x-show="pendingRowDelete !== null"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-1"
            class="w-full max-w-sm rounded-2xl border p-5 shadow-[0_20px_50px_rgba(15,23,42,0.22)]"
            :class="darkMode ? 'border-tile-line bg-[#141B23] text-[#E8EDF2]' : 'border-tile-line bg-white text-[#17212B]'"
        >
            <h3 class="text-base font-semibold">Hapus baris?</h3>
            <p class="mt-1.5 text-xs leading-relaxed" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                Baris <strong x-text="pendingRowDelete?.label"></strong> sudah berisi teks atau lampiran. Hapus baris ini dari daftar?
            </p>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="pendingRowDelete = null"
                    class="inline-flex h-9 items-center rounded-lg border px-3.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                    :class="darkMode ? 'border-field-line bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-field-line bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="confirmDeleteRow()"
                    class="inline-flex h-9 items-center rounded-lg bg-[#DC2626] px-3.5 text-xs font-medium text-white transition-all duration-150 hover:bg-[#B91C1C] active:scale-[0.98]"
                >
                    Hapus baris
                </button>
            </div>
        </div>
    </div>
</div>
