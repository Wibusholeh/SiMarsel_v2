@php
    $typeIcons = [
        'Video' => 'video',
        'Carousel' => 'carousel',
        'Singlepost' => 'image',
    ];
@endphp

<template x-if="selectedContent">
    <div class="space-y-5">
        {{-- Archived Info Banner --}}
        <div
            x-show="selectedContent.archived"
            class="flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm"
            :class="darkMode ? 'border-[#78350F] bg-[#291E0F] text-[#FCD34D]' : 'border-[#FDE68A] bg-[#FFFBEB] text-[#92400E]'"
        >
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg>
            <div>
                <p class="font-semibold">Konten diarsipkan</p>
                <p class="mt-0.5 text-xs opacity-90">
                    Konten ini disimpan sebagai arsip dan ditampilkan dalam mode baca.
                </p>
            </div>
        </div>

        {{-- Header --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <button
                    type="button"
                    @click="openWorksheet()"
                    class="mb-1 inline-flex items-center gap-1.5 text-xs font-medium transition-colors"
                    :class="darkMode ? 'text-[#94A3B8] hover:text-[#E8EDF2]' : 'text-[#64748B] hover:text-[#17212B]'"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    <span>CreativeDesk / Create Konten / Detail <span x-text="selectedContent.code"></span></span>
                </button>
                <h1 class="text-xl font-semibold tracking-tight sm:text-2xl" x-text="selectedContent.title"></h1>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center gap-1.5 text-tile-sub">
                        @foreach ($typeIcons as $typeName => $iconName)
                            <x-icon :name="$iconName" x-show="selectedContent.type === '{{ $typeName }}'" class="size-3.5" aria-hidden="true" />
                        @endforeach
                        <span x-text="selectedContent.type"></span>
                    </span>
                    <span class="text-tile-sub" aria-hidden="true">·</span>
                    <span class="text-tile-sub" x-text="optionLabel('apps', selectedContent.app)"></span>
                    <span class="text-tile-sub" aria-hidden="true">·</span>
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="inline-flex items-center gap-0.5">
                            <template x-for="dot in 7" :key="dot">
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="dot <= productionStatusObj(selectedContent.production_status).stage
                                        ? (productionStatusObj(selectedContent.production_status).semantic === 'danger' ? 'bg-[#DC2626]' : 'bg-[#3D5A80]')
                                        : (darkMode ? 'bg-[#334155]' : 'bg-[#CBD5E1]')"
                                ></span>
                            </template>
                        </span>
                        <span x-text="productionStatusObj(selectedContent.production_status).label"></span>
                    </span>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    @click="openWorksheet()"
                    class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-sm font-medium transition-colors"
                    :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                >
                    Kembali ke Worksheet
                </button>
                <button
                    type="button"
                    x-show="!selectedContent.archived"
                    @click="openEdit(selectedContent)"
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-[#3D5A80] px-4 text-sm font-medium text-white transition-colors hover:bg-[#324B6B]"
                >
                    Edit Konten
                </button>
            </div>
        </div>

        {{-- 2-Column Editorial Detail Layout --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_324px]">
            {{-- Left Editorial Sheet --}}
            <div class="space-y-5">
                {{-- Info Publikasi (when published) --}}
                <section
                    x-show="selectedContent.published_url || selectedContent.production_status === 'creative:7'"
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-[#14532D] bg-[#0F241A]' : 'border-[#BBF7D0] bg-[#F0FDF4]'"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#86EFAC]' : 'text-[#15803D]'">
                                Terpublikasi
                            </p>
                            <p class="mt-1 text-sm font-medium" x-text="selectedContent.published_date ? 'Tayang pada ' + readableDate(selectedContent.published_date) : 'Status publikasi aktif'"></p>
                            <p x-show="selectedContent.published_by_name" class="mt-0.5 text-xs opacity-80" x-text="'Oleh ' + selectedContent.published_by_name"></p>
                        </div>
                        <a
                            x-show="selectedContent.published_url"
                            :href="selectedContent.published_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#15803D] px-3.5 text-xs font-medium text-white hover:bg-[#166534]"
                        >
                            <span>Buka Postingan</span>
                        </a>
                    </div>
                </section>

                {{-- Kontrol Produksi & Penugasan (SAV-40) --}}
                <section
                    class="rounded-2xl border border-tile-line p-5"
                    :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                >
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Kontrol produksi &amp; penugasan</h2>
                        <span
                            x-show="workflowState === 'saving'"
                            x-cloak
                            class="inline-flex items-center gap-1.5 text-xs text-tile-sub"
                        >
                            <svg class="size-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"/></svg>
                            <span>Menyimpan perubahan...</span>
                        </span>
                    </div>

                    {{-- Workflow Error State --}}
                    <div
                        x-show="workflowState === 'error' && workflowError"
                        x-cloak
                        role="alert"
                        class="mb-4 flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs"
                        :class="darkMode ? 'border-[#7F1D1D] bg-[#2B1418] text-[#FCA5A5]' : 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]'"
                    >
                        <span x-text="workflowError"></span>
                        <button
                            type="button"
                            @click="retryWorkflow()"
                            class="shrink-0 rounded-md border px-2.5 py-1 text-[11px] font-semibold"
                            :class="darkMode ? 'border-[#FCA5A5]/40 text-[#FCA5A5]' : 'border-[#FCA5A5] text-[#B91C1C]'"
                        >
                            Coba lagi
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {{-- Tile 1: Editor Picker & Division (Versi A) --}}
                        <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'detail-editor') openMenu = null">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[11px] text-tile-label">PIC Produksi &amp; Divisi</p>
                                <button
                                    type="button"
                                    x-show="detailEditable && !selectedContent.archived"
                                    @click="toggleMenu('detail-editor')"
                                    :disabled="workflowState === 'saving'"
                                    :aria-expanded="openMenu === 'detail-editor'"
                                    aria-haspopup="listbox"
                                    aria-label="Pilih PIC Produksi"
                                    class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors disabled:opacity-50"
                                    :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                                >
                                    <span x-text="selectedContent.editor_account_id ? 'Ubah' : 'Pilih'"></span>
                                    <svg class="size-3 transition-transform duration-150" :class="openMenu === 'detail-editor' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                            </div>

                            <p
                                class="mt-1 text-sm font-medium"
                                :class="!editorObj(selectedContent.editor_account_id) || editorObj(selectedContent.editor_account_id)?.active === false ? 'text-tile-sub' : ''"
                                x-text="editorObj(selectedContent.editor_account_id)?.fullname ?? 'Belum ditugaskan'"
                            ></p>

                            <p
                                class="mt-0.5 text-xs text-tile-sub"
                                x-text="editorObj(selectedContent.editor_account_id)
                                    ? (editorObj(selectedContent.editor_account_id)?.active === false
                                        ? `${editorObj(selectedContent.editor_account_id)?.division_name ?? 'Tanpa Divisi'} · Nonaktif`
                                        : (editorObj(selectedContent.editor_account_id)?.division_name ?? 'Tanpa Divisi'))
                                    : 'Belum ada divisi'"
                            ></p>

                            {{-- Editor Picker Popover (Versi A) --}}
                            <div
                                x-show="openMenu === 'detail-editor'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top-left"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-2 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                role="listbox"
                                aria-label="Daftar kandidat PIC Produksi"
                            >
                                <div x-show="editorCandidatesLoading" class="px-2 py-2.5 text-xs text-tile-sub">
                                    Memuat kandidat PIC Produksi...
                                </div>

                                <div x-show="!editorCandidatesLoading && editorCandidatesError" class="px-2 py-2.5 text-xs text-[#DC2626]">
                                    <p x-text="editorCandidatesError"></p>
                                    <button
                                        type="button"
                                        @click="loadEditorCandidates()"
                                        class="mt-1.5 rounded-md border border-[#FCA5A5] px-2 py-0.5 text-[11px] font-semibold"
                                    >
                                        Coba lagi
                                    </button>
                                </div>

                                <div x-show="!editorCandidatesLoading && !editorCandidatesError && editorCandidates.length === 0" class="px-2 py-2.5 text-xs text-tile-sub">
                                    <p class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">Tidak ada kandidat PIC Produksi yang tersedia</p>
                                    <p class="mt-0.5 text-[11px]">Daftar kandidat mengikuti akun aktif dari sistem.</p>
                                </div>

                                <div x-show="!editorCandidatesLoading && !editorCandidatesError && editorCandidates.length > 0">
                                    <div class="max-h-[210px] space-y-0.5 overflow-y-auto">
                                        <template x-for="cand in editorCandidates" :key="cand.id">
                                            <button
                                                type="button"
                                                role="option"
                                                :aria-selected="selectedContent.editor_account_id === cand.id"
                                                @click="assignEditor(cand.id)"
                                                class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                                :class="selectedContent.editor_account_id === cand.id
                                                    ? 'bg-tile font-medium'
                                                    : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                            >
                                                <span class="flex size-4 items-center justify-center">
                                                    <x-icon name="check" x-show="selectedContent.editor_account_id === cand.id" class="size-3.5" aria-hidden="true" />
                                                </span>
                                                <span class="truncate text-[13px]" x-text="cand.fullname"></span>
                                                <span class="text-right text-xs text-tile-sub" x-text="cand.division_name ?? 'Tanpa Divisi'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Tile 2: Deadline (WIB) (SAV-44) --}}
                        <div class="rounded-xl border border-tile-line bg-tile p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[11px] text-tile-label">Deadline (WIB)</p>
                                <button
                                    type="button"
                                    x-show="detailEditable && !selectedContent.archived"
                                    @click="openDeadlineModal()"
                                    :disabled="workflowState === 'saving' || deadlineSaving"
                                    aria-label="Tetapkan atau Ubah Deadline"
                                    class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors disabled:opacity-50"
                                    :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                                >
                                    <span x-text="selectedContent.upload_date ? 'Ubah' : 'Tetapkan'"></span>
                                </button>
                            </div>
                            <p class="mt-1 text-sm font-medium" x-text="readableDate(selectedContent.upload_date)"></p>
                            <p class="mt-0.5 text-xs" :class="selectedContent.deadline_state === 'overdue' ? 'text-[#DC2626]' : 'text-tile-sub'" x-text="selectedContent.deadline_note"></p>
                        </div>

                        {{-- Tile 3: Status Produksi (contents.production_status) --}}
                        <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'detail-status') openMenu = null">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[11px] text-tile-label">Status Produksi</p>
                                <button
                                    type="button"
                                    x-show="detailEditable && !selectedContent.archived"
                                    @click="toggleMenu('detail-status')"
                                    :disabled="workflowState === 'saving'"
                                    :aria-expanded="openMenu === 'detail-status'"
                                    aria-haspopup="listbox"
                                    aria-label="Ubah Status Produksi"
                                    class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors disabled:opacity-50"
                                    :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                                >
                                    <span>Ubah</span>
                                    <svg class="size-3 transition-transform duration-150" :class="openMenu === 'detail-status' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                            </div>
                            <p class="mt-1 text-sm font-medium" x-text="productionStatusObj(selectedContent.production_status).label"></p>

                            {{-- Status Produksi Popover (Versi A) --}}
                            <div
                                x-show="openMenu === 'detail-status'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top-left"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-2 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                role="listbox"
                                aria-label="Pilih Status Produksi"
                            >
                                <div class="space-y-0.5">
                                    <template x-for="st in options.productionStatuses" :key="st.id">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="selectedContent.production_status === st.id"
                                            @click="updateProductionStatus(st.id)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                            :class="selectedContent.production_status === st.id
                                                ? 'bg-tile font-medium'
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center">
                                                <x-icon name="check" x-show="selectedContent.production_status === st.id" class="size-3.5" aria-hidden="true" />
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
                        <div class="relative rounded-xl border border-tile-line bg-tile p-3" @click.outside="if (openMenu === 'detail-talent') openMenu = null">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[11px] text-tile-label">Talent (Model / On-Camera)</p>
                                <button
                                    type="button"
                                    x-show="detailEditable && !selectedContent.archived"
                                    @click="toggleMenu('detail-talent')"
                                    :disabled="workflowState === 'saving'"
                                    :aria-expanded="openMenu === 'detail-talent'"
                                    aria-haspopup="listbox"
                                    aria-label="Ubah Talent"
                                    class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors disabled:opacity-50"
                                    :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                                >
                                    <span>Ubah</span>
                                    <svg class="size-3 transition-transform duration-150" :class="openMenu === 'detail-talent' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                            </div>
                            <p class="mt-1 text-sm font-medium" x-text="optionLabel('talentNames', selectedContent.talent_name, 'Belum dipilih')"></p>
                            <p class="mt-0.5 text-xs text-tile-sub" x-text="'Status Talent: ' + optionLabel('talentStatuses', selectedContent.talent_status, 'Belum ditetapkan')"></p>

                            {{-- Talent Popover (Versi A) --}}
                            <div
                                x-show="openMenu === 'detail-talent'"
                                x-cloak
                                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                                x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100 origin-top-left"
                                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                class="absolute left-0 z-40 mt-2 w-full rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                role="listbox"
                                aria-label="Pilih Talent dan Status Talent"
                            >
                                <div>
                                <p class="px-2 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-tile-label">Model / On-Camera</p>
                                <div class="space-y-0.5">
                                    <button
                                        type="button"
                                        role="option"
                                        :aria-selected="!selectedContent.talent_name"
                                        @click="updateTalent(null, selectedContent.talent_status)"
                                        class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                        :class="!selectedContent.talent_name
                                            ? 'bg-tile font-medium'
                                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                    >
                                        <span class="flex size-4 items-center justify-center">
                                            <x-icon name="check" x-show="!selectedContent.talent_name" class="size-3.5" aria-hidden="true" />
                                        </span>
                                        <span class="truncate text-[13px] text-tile-sub">Belum dipilih</span>
                                    </button>
                                    <template x-for="tal in options.talentNames" :key="tal.id">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="selectedContent.talent_name === tal.id"
                                            @click="updateTalent(tal.id, selectedContent.talent_status)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                            :class="selectedContent.talent_name === tal.id
                                                ? 'bg-tile font-medium'
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center">
                                                <x-icon name="check" x-show="selectedContent.talent_name === tal.id" class="size-3.5" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-[13px]" x-text="tal.label"></span>
                                        </button>
                                    </template>
                                </div>
                                </div>

                                <div class="mt-1 border-t border-tile-line pt-1">
                                    <p class="px-2 pt-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-tile-label">Status Talent</p>
                                    <div class="space-y-0.5">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="!selectedContent.talent_status"
                                            @click="updateTalent(selectedContent.talent_name, null)"
                                            class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                            :class="!selectedContent.talent_status
                                                ? 'bg-tile font-medium'
                                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                        >
                                            <span class="flex size-4 items-center justify-center">
                                                <x-icon name="check" x-show="!selectedContent.talent_status" class="size-3.5" aria-hidden="true" />
                                            </span>
                                            <span class="truncate text-[13px]">Belum ditetapkan</span>
                                        </button>
                                        <template x-for="ts in options.talentStatuses" :key="ts.id">
                                            <button
                                                type="button"
                                                role="option"
                                                :aria-selected="selectedContent.talent_status === ts.id"
                                                @click="updateTalent(selectedContent.talent_name, ts.id)"
                                                class="grid w-full grid-cols-[16px_minmax(0,1fr)] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#3D5A80]"
                                                :class="selectedContent.talent_status === ts.id
                                                    ? 'bg-tile font-medium'
                                                    : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                            >
                                                <span class="flex size-4 items-center justify-center">
                                                    <x-icon name="check" x-show="selectedContent.talent_status === ts.id" class="size-3.5" aria-hidden="true" />
                                                </span>
                                                <span class="truncate text-[13px]" x-text="ts.label"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Tile 5: Prioritas --}}
                        <div class="rounded-xl border border-tile-line bg-tile p-3">
                            <p class="text-[11px] text-tile-label">Prioritas</p>
                            <p class="mt-1 text-sm font-medium" x-text="optionLabel('priorities', selectedContent.priority)"></p>
                        </div>

                        {{-- Tile 6: Link Hasil (Exactly 1 URL field per content) --}}
                        <div class="rounded-xl border border-tile-line bg-tile p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[11px] text-tile-label">Link Hasil</p>
                                <button
                                    type="button"
                                    x-show="detailEditable && !selectedContent.archived && !linkEditorOpen"
                                    @click="openLinkEditor()"
                                    :disabled="workflowState === 'saving'"
                                    aria-label="Kelola Link Hasil"
                                    class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition-colors disabled:opacity-50"
                                    :class="darkMode ? 'text-[#8FB0D6] hover:bg-white/10' : 'text-[#3D5A80] hover:bg-black/5'"
                                    x-text="selectedContent.link ? 'Ubah' : 'Isi Link'"
                                ></button>
                            </div>

                            <div x-show="!linkEditorOpen">
                                <template x-if="selectedContent.link">
                                    <div class="mt-1 flex items-center justify-between gap-2">
                                        <span class="truncate text-xs font-medium" :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'" x-text="selectedContent.link"></span>
                                        <a
                                            :href="selectedContent.link"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="shrink-0 rounded-md border border-tile-line px-2 py-0.5 text-[11px] font-medium"
                                            :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
                                        >
                                            Buka
                                        </a>
                                    </div>
                                </template>
                                <p x-show="!selectedContent.link" class="mt-1 text-xs text-tile-sub">Belum ada Link Hasil</p>
                            </div>

                            <div x-show="linkEditorOpen" x-cloak class="mt-1.5 space-y-2">
                                <input
                                    type="url"
                                    x-model="linkDraft"
                                    @keydown.enter.prevent="saveResultLink()"
                                    @keydown.escape.prevent="cancelLinkEditor()"
                                    placeholder="https://drive.google.com/..."
                                    aria-label="URL Link Hasil"
                                    class="h-8 w-full rounded-lg border px-2.5 text-xs focus:border-[#3D5A80] focus:outline-none"
                                    :class="[
                                        darkMode ? 'border-tile-line bg-[#141B23] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-tile-line bg-white text-[#17212B] placeholder:text-[#94A3B8]',
                                        linkError ? 'border-[#DC2626]' : ''
                                    ]"
                                />
                                <p x-show="linkError" class="text-[11px] text-[#DC2626]" x-text="linkError"></p>
                                <div class="flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="cancelLinkEditor()"
                                        class="rounded-md border border-tile-line px-2 py-1 text-[11px] font-medium"
                                        :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="button"
                                        @click="saveResultLink()"
                                        class="rounded-md bg-[#3D5A80] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#324B6B]"
                                    >
                                        Simpan
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Video --}}
                <section
                    x-show="selectedContent.type === 'Video'"
                    class="space-y-5 rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div>
                        <h2 class="text-sm font-semibold">Info awal / konsep</h2>
                        <p class="mt-1.5 text-sm leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.sheet?.concept || 'Belum ada konsep singkat.'"></p>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                        <h3 class="mb-3 text-sm font-semibold">Naskah &amp; tahapan Video</h3>
                        <div class="space-y-3">
                            <template x-for="(stage, idx) in (selectedContent.sheet?.stages ?? [])" :key="stage.id ?? idx">
                                <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold" x-text="(idx + 1) + '. ' + stage.label"></span>
                                        <span
                                            x-show="stage.footage_url"
                                            class="truncate text-[11px] text-[#3D5A80]"
                                            x-text="stage.footage_name || stage.footage_url"
                                        ></span>
                                    </div>
                                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="stage.script || '-'"></p>
                                    <p x-show="stage.editing_note" class="mt-2 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                        Catatan editing: <span x-text="stage.editing_note"></span>
                                    </p>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Vertical Captions: TikTok di atas, Instagram di bawah --}}
                    <div class="space-y-4 border-t pt-4" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                        <h3 class="text-sm font-semibold">Caption publikasi Video</h3>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption TikTok</p>
                            <p class="mt-1.5 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_tiktok || 'Belum diisi.'"></p>
                        </div>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption Instagram</p>
                            <p class="mt-1.5 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Carousel --}}
                <section
                    x-show="selectedContent.type === 'Carousel'"
                    class="space-y-5 rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <div>
                        <h2 class="text-sm font-semibold">Tema Carousel</h2>
                        <p class="mt-1.5 text-sm" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.sheet?.theme || 'Belum ada tema.'"></p>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                        <h3 class="mb-3 text-sm font-semibold">Daftar Slide Carousel</h3>
                        <div class="space-y-3">
                            <template x-for="(slide, idx) in (selectedContent.sheet?.slides ?? [])" :key="slide.id ?? idx">
                                <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                                    <p class="text-xs font-semibold" x-text="(idx + 1) + '. ' + slide.label"></p>
                                    <p class="mt-1.5 text-sm" x-text="slide.text || '-'"></p>
                                    <p x-show="slide.visual_note" class="mt-2 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                        Arahan visual: <span x-text="slide.visual_note"></span>
                                    </p>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="border-t pt-4" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                        <h3 class="mb-2 text-sm font-semibold">Caption Instagram</h3>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>

                {{-- Detail Isi Konten: Singlepost --}}
                <section
                    x-show="selectedContent.type === 'Singlepost'"
                    class="space-y-4 rounded-2xl border p-5"
                    :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
                >
                    <h2 class="text-sm font-semibold">Brief Singlepost</h2>
                    <div class="grid grid-cols-1 gap-3.5">
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Sumber / Referensi</p>
                            <p class="mt-1 text-sm" x-text="selectedContent.sheet?.reference || '-'"></p>
                        </div>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Judul / Hook visual</p>
                            <p class="mt-1 text-sm font-medium" x-text="selectedContent.sheet?.visual_hook || '-'"></p>
                        </div>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Arahan Image</p>
                            <p class="mt-1 text-sm" x-text="selectedContent.sheet?.image_direction || '-'"></p>
                        </div>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Isi &amp; CTA</p>
                            <p class="mt-1 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.body_cta || '-'"></p>
                        </div>
                        <div class="rounded-xl border border-tile-line bg-tile p-3.5">
                            <p class="text-[11px] font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Caption Instagram</p>
                            <p class="mt-1 whitespace-pre-line text-sm" x-text="selectedContent.sheet?.caption_instagram || 'Belum diisi.'"></p>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Right Rail: Resume Konten + Riwayat Konten --}}
            <aside
                class="rounded-2xl border p-5 lg:sticky lg:top-6"
                :class="darkMode ? 'border-tile-line bg-[#141B23]' : 'border-tile-line bg-white'"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                        :class="selectedContent.type === 'Video'
                            ? (darkMode ? 'bg-[#17293D] text-[#60A5FA]' : 'bg-[#EFF6FF] text-[#2563EB]')
                            : selectedContent.type === 'Carousel'
                                ? (darkMode ? 'bg-[#261E3B] text-[#C4B5FD]' : 'bg-[#F5F3FF] text-[#7C3AED]')
                                : (darkMode ? 'bg-[#122D2B] text-[#5EEAD4]' : 'bg-[#F0FDFA] text-[#3D5A80]')"
                    >
                        <svg x-show="selectedContent.type === 'Video'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                        <svg x-show="selectedContent.type === 'Carousel'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                        <svg x-show="selectedContent.type === 'Singlepost'" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold leading-tight">Resume konten</p>
                        <p class="mt-0.5 text-xs" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'" x-text="selectedContent.code + ' · ' + selectedContent.type"></p>
                    </div>
                </div>

                <dl class="mt-4 space-y-2.5 border-y py-3.5 text-xs" :class="darkMode ? 'border-tile-line' : 'border-tile-line'">
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Apps</dt>
                        <dd class="font-medium" x-text="optionLabel('apps', selectedContent.app)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Prioritas</dt>
                        <dd class="font-medium" x-text="optionLabel('priorities', selectedContent.priority)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Deadline</dt>
                        <dd class="text-right font-medium" x-text="readableDate(selectedContent.upload_date)"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">PIC Produksi</dt>
                        <dd class="text-right font-medium" x-text="editorObj(selectedContent.editor_account_id)?.fullname ?? 'Belum ditugaskan'"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Divisi</dt>
                        <dd
                            class="text-right font-medium"
                            x-text="editorObj(selectedContent.editor_account_id) ? (editorObj(selectedContent.editor_account_id)?.division_name ?? 'Tanpa Divisi') : 'Belum ada divisi'"
                        ></dd>
                    </div>
                    <div x-show="selectedContent.type === 'Video'" class="flex items-center justify-between gap-2">
                        <dt :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Talent</dt>
                        <dd class="font-medium" x-text="optionLabel('talentNames', selectedContent.talent_name, 'Belum dipilih')"></dd>
                    </div>
                    <div x-show="selectedContent.notes" class="pt-1">
                        <dt class="mb-1" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">Catatan</dt>
                        <dd class="leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'" x-text="selectedContent.notes"></dd>
                    </div>
                </dl>

                {{-- Riwayat Konten --}}
                <div class="mt-4">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="text-xs font-semibold uppercase tracking-wider" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                            Riwayat Konten
                        </h3>
                        <span class="text-[11px] tabular-nums" :class="darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]'" x-text="(selectedContent.events?.length ?? 0) + ' aktivitas'"></span>
                    </div>

                    {{-- History Loading State --}}
                    <div x-show="historyState === 'loading'" x-cloak class="space-y-2.5" aria-busy="true" aria-label="Memuat riwayat konten">
                        <div class="h-16 animate-pulse rounded-xl border border-tile-line bg-tile"></div>
                        <div class="h-16 animate-pulse rounded-xl border border-tile-line bg-tile"></div>
                    </div>

                    {{-- History Error State --}}
                    <div
                        x-show="historyState === 'error'"
                        x-cloak
                        role="alert"
                        class="rounded-xl border p-3 text-xs"
                        :class="darkMode ? 'border-[#7F1D1D] bg-[#2B1418] text-[#FCA5A5]' : 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]'"
                    >
                        <p x-text="historyError || 'Gagal memuat riwayat konten.'"></p>
                        <button
                            type="button"
                            @click="retryHistoryLoad()"
                            class="mt-2 rounded-md border px-2.5 py-1 text-[11px] font-semibold"
                            :class="darkMode ? 'border-[#FCA5A5]/40 text-[#FCA5A5]' : 'border-[#FCA5A5] text-[#B91C1C]'"
                        >
                            Coba lagi
                        </button>
                    </div>

                    <template x-if="historyState === 'success' && (!selectedContent.events || selectedContent.events.length === 0)">
                        <p class="rounded-xl border border-tile-line bg-tile p-3 text-xs text-tile-sub">
                            Belum ada catatan perubahan untuk konten ini.
                        </p>
                    </template>

                    <ol x-show="historyState === 'success' && selectedContent.events && selectedContent.events.length > 0" class="space-y-3">
                        <template x-for="ev in (selectedContent.events ?? [])" :key="ev.id">
                            <li class="rounded-xl border border-tile-line bg-tile p-3 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span
                                        class="font-semibold"
                                        x-text="historyEventLabel(ev)"
                                    ></span>
                                    <span class="text-[10px]" :class="darkMode ? 'text-[#64748B]' : 'text-[#94A3B8]'" x-text="ev.at"></span>
                                </div>
                                <template x-if="isInitialDeadlineEvent(ev)">
                                    <p class="mt-1" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                        <span>Deadline pertama kali ditetapkan: </span>
                                        <span class="font-medium tabular-nums" x-text="ev.to_value"></span>
                                    </p>
                                </template>
                                <template x-if="!isInitialDeadlineEvent(ev)">
                                    <p class="mt-1" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#334155]'">
                                        <span class="tabular-nums" x-text="ev.from_value ? ev.from_value : 'Kosong'"></span>
                                        <span class="mx-1 opacity-60">-&gt;</span>
                                        <span class="font-medium tabular-nums" x-text="ev.to_value ? ev.to_value : 'Kosong'"></span>
                                    </p>
                                </template>
                                <p x-show="ev.reason" class="mt-1.5 rounded-md px-2 py-1 text-[11px]" :class="darkMode ? 'bg-[#141B23] text-[#CBD5E1]' : 'bg-white text-[#475569]'">
                                    Alasan: <span x-text="ev.reason"></span>
                                </p>
                                <p class="mt-1.5 text-[11px]" :class="darkMode ? 'text-[#94A3B8]' : 'text-[#64748B]'">
                                    <span x-text="ev.actor_name"></span>
                                    <span x-show="ev.actor_active === false" class="ml-1 text-[#DC2626]">· Nonaktif</span>
                                </p>
                            </li>
                        </template>
                    </ol>
                </div>
            </aside>
        </div>

        {{-- Dialog: Tetapkan / Ubah Deadline & Alasan Perubahan (SAV-44) --}}
        <div
            x-show="deadlineModalOpen"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click.self="closeDeadlineModal()"
            @keydown.escape.window="if (deadlineModalOpen) closeDeadlineModal()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ck-deadline-dialog-title"
        >
            <div
                x-show="deadlineModalOpen"
                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-1"
                class="w-full max-w-md rounded-2xl border border-tile-line p-5 shadow-xl"
                :class="darkMode ? 'bg-[#141B23] text-[#E8EDF2]' : 'bg-white text-[#17212B]'"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="ck-deadline-dialog-title" class="text-base font-semibold" x-text="selectedContent.upload_date ? 'Ubah Deadline Konten' : 'Tetapkan Deadline Konten'"></h3>
                        <p class="mt-1 text-xs leading-relaxed text-tile-sub">
                            <template x-if="!selectedContent.upload_date">
                                <span>Pengisian deadline pertama kali akan dicatat di Riwayat Konten tanpa alasan perubahan.</span>
                            </template>
                            <template x-if="selectedContent.upload_date">
                                <span>
                                    Deadline saat ini: <strong class="font-semibold" x-text="readableDate(selectedContent.upload_date)"></strong>.
                                    Perubahan ke tanggal berbeda wajib disertai alasan.
                                </span>
                            </template>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeDeadlineModal()"
                        :disabled="deadlineSaving"
                        aria-label="Tutup dialog deadline"
                        class="rounded-lg p-1 text-tile-sub transition-colors hover:bg-tile disabled:opacity-50"
                    >
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                    </button>
                </div>

                <div
                    x-show="deadlineSubmitError"
                    x-cloak
                    role="alert"
                    class="mt-3 rounded-xl border px-3 py-2 text-xs"
                    :class="darkMode ? 'border-[#7F1D1D] bg-[#2B1418] text-[#FCA5A5]' : 'border-[#FECACA] bg-[#FEF2F2] text-[#B91C1C]'"
                    x-text="deadlineSubmitError"
                ></div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="ck-deadline-date-input" class="block text-xs font-semibold">
                            Tanggal Deadline (WIB) <span class="text-[#DC2626]">*</span>
                        </label>
                        <input
                            id="ck-deadline-date-input"
                            type="date"
                            x-model="deadlineDraftDate"
                            @input="delete deadlineErrors.date"
                            class="mt-1.5 h-10 w-full rounded-xl border px-3 text-sm tabular-nums outline-none transition-colors focus:border-[#3D5A80]"
                            :class="[
                                darkMode ? 'border-field-line bg-[#11171E] text-[#E8EDF2]' : 'border-field-line bg-white text-[#17212B]',
                                deadlineErrors.date ? 'border-[#DC2626]' : ''
                            ]"
                        >
                        <p x-show="deadlineErrors.date" x-cloak class="mt-1 text-xs text-[#DC2626]" x-text="deadlineErrors.date"></p>
                        <p x-show="!deadlineErrors.date && isDeadlineUnchanged" x-cloak class="mt-1 text-[11px] text-tile-sub">
                            Tanggal sama dengan deadline saat ini. Tidak ada perubahan baru yang akan dicatat.
                        </p>
                    </div>

                    <div x-show="deadlineRequiresReason" x-cloak>
                        <label for="ck-deadline-reason-input" class="block text-xs font-semibold">
                            Alasan perubahan deadline <span class="text-[#DC2626]">*</span>
                        </label>
                        <textarea
                            id="ck-deadline-reason-input"
                            rows="3"
                            x-model="deadlineDraftReason"
                            @input="delete deadlineErrors.reason"
                            placeholder="Contoh: Menunggu revisi materi dari tim akademik atau penyesuaian jadwal studio."
                            class="mt-1.5 w-full rounded-xl border px-3 py-2 text-sm outline-none transition-colors focus:border-[#3D5A80]"
                            :class="[
                                darkMode ? 'border-field-line bg-[#11171E] text-[#E8EDF2] placeholder:text-[#64748B]' : 'border-field-line bg-white text-[#17212B] placeholder:text-[#94A3B8]',
                                deadlineErrors.reason ? 'border-[#DC2626]' : ''
                            ]"
                        ></textarea>
                        <p x-show="deadlineErrors.reason" x-cloak class="mt-1 text-xs text-[#DC2626]" x-text="deadlineErrors.reason"></p>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="closeDeadlineModal()"
                        :disabled="deadlineSaving"
                        class="inline-flex h-9 items-center justify-center rounded-lg border px-3.5 text-xs font-semibold transition-colors disabled:opacity-50"
                        :class="darkMode ? 'border-[#2B3746] bg-[#161E27] text-[#CBD5E1] hover:bg-[#1E293B]' : 'border-[#D5DDE5] bg-white text-[#334155] hover:bg-[#F8FAFC]'"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="saveDeadlineChange()"
                        :disabled="deadlineSaving"
                        class="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-[#3D5A80] px-4 text-xs font-semibold text-white transition-colors hover:bg-[#324B6B] disabled:opacity-50"
                    >
                        <svg x-show="deadlineSaving" x-cloak class="size-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"/></svg>
                        <span x-text="deadlineSaving ? 'Menyimpan...' : (selectedContent.upload_date ? 'Simpan Perubahan' : 'Tetapkan Deadline')"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
