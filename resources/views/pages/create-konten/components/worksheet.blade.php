<div class="space-y-4">
    {{-- Page Header --}}
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold" :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'">
                CreativeDesk / Create Konten
            </p>
            <div class="mt-1 flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold tracking-tight" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                    Create Konten
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                @click="openCreate('Video')"
                class="inline-flex h-9 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold transition-all duration-150 active:scale-[0.98] focus-visible:outline-2 focus-visible:outline-offset-2"
                :class="darkMode
                    ? 'bg-[#8FB0D6] text-[#151B22] hover:bg-[#A6C1E0] focus-visible:outline-[#8FB0D6]'
                    : 'bg-[#3D5A80] text-white hover:bg-[#324B6B] focus-visible:outline-[#3D5A80]'"
            >
                <x-icon name="plus" class="size-4" />
                Buat Konten
            </button>
        </div>
    </header>

    {{-- Resume Summary Strip --}}
    <section
        aria-label="Ringkasan konten"
        class="grid grid-cols-2 gap-3 rounded-xl border p-3.5 sm:grid-cols-5"
        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
    >
        <div>
            <p class="text-[11px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Resume konten (Nov 2026)</p>
            <p class="mt-0.5 text-sm font-bold tabular-nums" x-text="`${summary.total} konten`"></p>
        </div>
        <div>
            <p class="text-[11px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Komposisi tipe</p>
            <p class="mt-0.5 text-xs font-semibold tabular-nums" x-text="`${summary.byType.Video} Video · ${summary.byType.Carousel} Carousel · ${summary.byType.Singlepost} Singlepost`"></p>
        </div>
        <div>
            <p class="text-[11px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Status produksi</p>
            <p class="mt-0.5 text-xs font-semibold tabular-nums" x-text="`${summary.inProgress} diproses · ${summary.revision} revisi · ${summary.published} tayang`"></p>
        </div>
        <div>
            <p class="text-[11px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Terlambat</p>
            <p
                class="mt-0.5 text-sm font-bold tabular-nums"
                :class="darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]'"
                x-text="`${summary.overdue} konten`"
            ></p>
        </div>
        <div class="col-span-2 flex items-center sm:col-span-1 sm:justify-end">
            <p class="text-xs tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-text="`${summary.noDeadline} konten belum ditetapkan deadline`"></p>
        </div>
    </section>

    {{-- Filter Bar --}}
    <section
        aria-label="Filter Worksheet Create Konten"
        class="space-y-3 rounded-xl border p-3.5"
        :class="darkMode ? 'border-tile-line bg-[#18212B]' : 'border-tile-line bg-[#F0F4F8]'"
    >
        {{-- Row 1: Segmented Type + Search + Apps + Period --}}
        <div class="flex flex-wrap items-center gap-2.5 max-sm:relative">
            <div
                class="inline-flex rounded-full border p-1"
                :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                role="tablist"
                aria-label="Filter tipe konten"
            >
                <template x-for="tab in [{ id: 'all', label: 'Semua' }, { id: 'Video', label: 'Video' }, { id: 'Carousel', label: 'Carousel' }, { id: 'Singlepost', label: 'Singlepost' }]" :key="tab.id">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="filters.type === tab.id"
                        @click="setTypeFilter(tab.id)"
                        class="rounded-full px-3 py-1 text-xs font-semibold transition-colors"
                        :class="filters.type === tab.id
                            ? (darkMode ? 'bg-[#8FB0D6] text-[#151B22]' : 'bg-[#3D5A80] text-white')
                            : (darkMode ? 'text-[#9AA6B2] hover:text-[#E8EDF2]' : 'text-[#556270] hover:text-[#17212B]')"
                        x-text="tab.label"
                    ></button>
                </template>
            </div>

            <div class="relative min-w-[200px] flex-1">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 opacity-60" />
                <input
                    type="search"
                    x-model="filters.search"
                    @input="page = 1"
                    placeholder="Cari judul konten"
                    aria-label="Cari judul konten"
                    class="h-9 w-full rounded-lg border pr-3 pl-9 text-xs transition-colors focus:outline-none"
                    :class="darkMode
                        ? 'border-field-line bg-field text-[#E8EDF2] placeholder:text-[#9AA6B2] focus:border-[#8FB0D6]'
                        : 'border-field-line bg-white text-[#17212B] placeholder:text-[#556270] focus:border-[#3D5A80]'"
                />
            </div>

            {{-- Custom Popover: Apps --}}
            <div class="relative" @click.outside="if (openMenu === 'app') openMenu = null">
                <button
                    type="button"
                    @click="toggleMenu('app')"
                    aria-label="Filter Apps"
                    :aria-expanded="openMenu === 'app'"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-all duration-150 active:scale-[0.98]"
                    :class="openMenu === 'app'
                        ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2] ring-2 ring-[#8FB0D6]/20' : 'border-[#3D5A80] bg-white text-[#17212B] ring-2 ring-[#3D5A80]/15')
                        : filters.app !== 'all'
                            ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                            : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                >
                    <span>Apps: <span x-text="appFilterLabel"></span></span>
                    <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'app' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>

                <div
                    x-show="openMenu === 'app'"
                    x-cloak
                    x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top"
                    x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 origin-top"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                    class="absolute right-0 z-40 mt-2 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
                    :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                >
                    <button
                        type="button"
                        @click="selectFilter('app', 'all')"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors"
                        :class="filters.app === 'all'
                            ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold')
                            : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                    >
                        <span>Semua</span>
                        <svg x-show="filters.app === 'all'" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    </button>
                    <template x-for="app in options.apps" :key="app.id">
                        <button
                            type="button"
                            @click="selectFilter('app', app.id)"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors"
                            :class="filters.app === app.id
                                ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold')
                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span x-text="app.label"></span>
                            <svg x-show="filters.app === app.id" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Custom Popover: Periode WIB (FigCraft Bar Filter Style) --}}
            <div class="sm:relative" @click.outside="if (openMenu === 'period') openMenu = null">
                <button
                    type="button"
                    @click="toggleMenu('period')"
                    aria-label="Filter Periode WIB"
                    :aria-expanded="openMenu === 'period'"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-all duration-150 active:scale-[0.98]"
                    :class="openMenu === 'period'
                        ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2] ring-2 ring-[#8FB0D6]/20' : 'border-[#3D5A80] bg-white text-[#17212B] ring-2 ring-[#3D5A80]/15')
                        : periodPreset !== 'this_month'
                            ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                            : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                >
                    <x-icon name="calendar" class="size-3.5 opacity-75" />
                    <span x-text="activePeriod.badge"></span>
                    <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'period' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>

                <div
                    x-show="openMenu === 'period'"
                    x-cloak
                    x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-right"
                    x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100 origin-top-right"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                    class="absolute right-0 z-40 mt-2 w-[360px] max-w-[92vw] overflow-hidden rounded-2xl border shadow-[0_16px_40px_rgba(23,33,43,0.16)] max-sm:left-0 max-sm:right-0 max-sm:w-full max-sm:max-w-none"
                    :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                >
                    <div class="grid grid-cols-1 sm:grid-cols-[136px_minmax(0,1fr)]">
                        {{-- Presets --}}
                        <div class="grid grid-cols-2 gap-1 border-b p-2.5 sm:block sm:space-y-1 sm:border-r sm:border-b-0" :class="darkMode ? 'border-[#26303A]' : 'border-[#EEF1F4]'">
                            <template x-for="preset in periodPresets" :key="preset.id">
                                <button
                                    type="button"
                                    @click="selectPeriodPreset(preset.id)"
                                    class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-xs font-medium transition-colors"
                                    :class="periodPreset === preset.id
                                        ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold')
                                        : (darkMode ? 'text-[#CBD5E1] hover:bg-[#1B232C]' : 'text-[#334155] hover:bg-[#F5F7FA]')"
                                >
                                    <span x-text="preset.label"></span>
                                    <svg x-show="periodPreset === preset.id" class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                </button>
                            </template>
                        </div>

                        {{-- Mini Calendar (November 2026) --}}
                        <div class="p-3">
                            <div class="mb-2.5 flex items-center justify-between text-xs font-semibold">
                                <span class="opacity-50">&lsaquo;</span>
                                <span x-text="periodPreset === 'last_month' ? 'Oktober 2026' : 'November 2026'"></span>
                                <span class="opacity-50">&rsaquo;</span>
                            </div>
                            <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-medium" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#64748B]'">
                                <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                            </div>
                            <div class="grid grid-cols-7 gap-y-1 text-center text-[11px] tabular-nums">
                                <span class="col-span-6"></span>
                                <template x-for="day in 30" :key="day">
                                    <span
                                        class="inline-flex h-6 items-center justify-center font-medium transition-colors"
                                        :class="day === activePeriod.start || day === activePeriod.end
                                            ? (darkMode ? 'rounded-md bg-[#8FB0D6] text-[#151B22] font-bold' : 'rounded-md bg-[#3D5A80] text-white font-bold')
                                            : (day > activePeriod.start && day < activePeriod.end)
                                                ? (darkMode ? 'bg-[#1D2C3D] text-[#E8EDF2]' : 'bg-[#EDF2F8] text-[#17212B]')
                                                : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')"
                                        x-text="day"
                                    ></span>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between border-t px-3.5 py-2 text-[11px]"
                        :class="darkMode ? 'border-[#26303A] bg-[#11171D] text-[#9AA6B2]' : 'border-[#EEF1F4] bg-[#FAFBFD] text-[#556270]'"
                    >
                        <span class="font-medium tabular-nums" x-text="activePeriod.range"></span>
                        <span>Zona waktu WIB</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Row 2: Secondary Custom Popover Filters + Reset --}}
        <div class="flex flex-wrap items-center justify-between gap-2 max-sm:relative">
            <div class="flex flex-wrap items-center gap-2">
                {{-- Status Produksi Popover --}}
                <div class="relative" @click.outside="if (openMenu === 'status') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('status')"
                        aria-label="Filter Status Produksi"
                        class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'status'
                            ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2]' : 'border-[#3D5A80] bg-white text-[#17212B]')
                            : filters.productionStatus !== 'all'
                                ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                                : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                    >
                        <span>Status Produksi: <strong class="font-semibold" x-text="statusFilterLabel"></strong></span>
                        <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'status' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <div
                        x-show="openMenu === 'status'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-52 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
                        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                    >
                        <button
                            type="button"
                            @click="selectFilter('productionStatus', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.productionStatus === 'all' ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span>Semua</span>
                            <svg x-show="filters.productionStatus === 'all'" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </button>
                        <template x-for="st in options.productionStatuses" :key="st.id">
                            <button
                                type="button"
                                @click="selectFilter('productionStatus', st.id)"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="filters.productionStatus === st.id ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                            >
                                <span x-text="st.label"></span>
                                <svg x-show="filters.productionStatus === st.id" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Editor Popover --}}
                <div class="sm:relative" @click.outside="if (openMenu === 'editor') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('editor')"
                        aria-label="Filter PIC Produksi"
                        class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'editor'
                            ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2]' : 'border-[#3D5A80] bg-white text-[#17212B]')
                            : filters.editorId !== 'all'
                                ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                                : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                    >
                        <span>PIC Produksi: <strong class="font-semibold" x-text="editorFilterLabel"></strong></span>
                        <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'editor' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <div
                        x-show="openMenu === 'editor'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-56 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)] max-sm:right-0 max-sm:w-auto"
                        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                    >
                        <button
                            type="button"
                            @click="selectFilter('editorId', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.editorId === 'all' ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span>Semua</span>
                            <svg x-show="filters.editorId === 'all'" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </button>
                        <template x-for="ed in options.editors" :key="ed.id">
                            <button
                                type="button"
                                @click="selectFilter('editorId', String(ed.id))"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="String(filters.editorId) === String(ed.id) ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                            >
                                <span x-text="ed.active ? (ed.fullname ?? ed.name) : `${ed.fullname ?? ed.name} · Nonaktif`"></span>
                                <svg x-show="String(filters.editorId) === String(ed.id)" class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- Divisi Popover --}}
                <div class="relative" @click.outside="if (openMenu === 'division') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('division')"
                        aria-label="Filter Divisi"
                        class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'division'
                            ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2]' : 'border-[#3D5A80] bg-white text-[#17212B]')
                            : filters.divisionId !== 'all'
                                ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                                : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                    >
                        <span>Divisi: <strong class="font-semibold" x-text="divisionFilterLabel"></strong></span>
                        <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'division' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <div
                        x-show="openMenu === 'division'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
                        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                    >
                        <button
                            type="button"
                            @click="selectFilter('divisionId', 'all')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.divisionId === 'all' ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span>Semua</span>
                            <svg x-show="filters.divisionId === 'all'" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </button>
                        <template x-for="div in options.divisions" :key="div.id">
                            <button
                                type="button"
                                @click="selectFilter('divisionId', String(div.id))"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="String(filters.divisionId) === String(div.id) ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                            >
                                <span x-text="div.name"></span>
                                <svg x-show="String(filters.divisionId) === String(div.id)" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </button>
                        </template>
                        <button
                            type="button"
                            @click="selectFilter('divisionId', 'none')"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                            :class="filters.divisionId === 'none' ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span>Tanpa Divisi</span>
                            <svg x-show="filters.divisionId === 'none'" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Deadline Popover --}}
                <div class="relative" @click.outside="if (openMenu === 'deadline') openMenu = null">
                    <button
                        type="button"
                        @click="toggleMenu('deadline')"
                        aria-label="Filter Deadline"
                        class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-all duration-150 active:scale-[0.98]"
                        :class="openMenu === 'deadline'
                            ? (darkMode ? 'border-[#8FB0D6] bg-[#1B2634] text-[#E8EDF2]' : 'border-[#3D5A80] bg-white text-[#17212B]')
                            : filters.deadline !== 'all'
                                ? (darkMode ? 'border-[#344A64] bg-[#1B2938] text-[#8FB0D6]' : 'border-[#CBD8E8] bg-[#EFF4FA] text-[#3D5A80]')
                                : (darkMode ? 'border-field-line bg-[#151B22] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-field-line bg-white text-[#17212B] hover:bg-[#F8FAFB]')"
                    >
                        <span>Deadline: <strong class="font-semibold" x-text="deadlineFilterLabel"></strong></span>
                        <svg class="size-3.5 transition-transform duration-150" :class="openMenu === 'deadline' ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <div
                        x-show="openMenu === 'deadline'"
                        x-cloak
                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100 origin-top-left"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                        class="absolute left-0 z-40 mt-1.5 w-48 rounded-xl border p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
                        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                    >
                        <template x-for="dl in deadlineOptions" :key="dl.id">
                            <button
                                type="button"
                                @click="selectFilter('deadline', dl.id)"
                                class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-xs transition-colors"
                                :class="filters.deadline === dl.id ? (darkMode ? 'bg-[#1D2C3D] text-[#8FB0D6] font-semibold' : 'bg-[#EDF2F8] text-[#3D5A80] font-semibold') : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                            >
                                <span x-text="dl.label"></span>
                                <svg x-show="filters.deadline === dl.id" class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <button
                type="button"
                x-show="activeFilterCount > 0"
                x-cloak
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                @click="resetFilters()"
                class="text-xs font-semibold transition-colors"
                :class="darkMode ? 'text-[#8FB0D6] hover:underline' : 'text-[#3D5A80] hover:underline'"
                x-text="`Reset filter (${activeFilterCount})`"
            ></button>
        </div>
    </section>

    {{-- UI State: Loading --}}
    <div
        x-show="uiState === 'loading'"
        x-cloak
        data-state="loading"
        class="space-y-3 rounded-xl border p-4"
        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
        aria-busy="true"
    >
        <template x-for="row in 5" :key="row">
            <div class="h-10 rounded-lg" :class="darkMode ? 'bg-[#1B232C]' : 'bg-[#EEF1F4]'"></div>
        </template>
    </div>

    {{-- UI State: Error --}}
    <div
        x-show="uiState === 'error'"
        x-cloak
        data-state="error"
        class="rounded-xl border px-6 py-10 text-center"
        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
    >
        <x-icon name="alert" class="mx-auto size-6" ::class="darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]'" />
        <p class="mt-2 text-sm font-semibold">Daftar konten gagal dimuat</p>
        <p class="mt-1 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
            Terjadi gangguan saat mengambil data Worksheet. Coba muat ulang.
        </p>
        <button
            type="button"
            @click="retryLoad()"
            class="mt-4 inline-flex h-9 items-center rounded-lg border px-4 text-xs font-semibold"
            :class="darkMode ? 'border-[#5F6B78] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-[#7D8995] text-[#17212B] hover:bg-[#F8FAFB]'"
        >
            Muat Ulang
        </button>
    </div>

    {{-- UI State: Not Found --}}
    <div
        x-show="uiState === 'not-found'"
        x-cloak
        data-state="not-found"
        class="rounded-xl border px-6 py-10 text-center"
        :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
    >
        <p class="text-sm font-semibold">Konten tidak ditemukan atau sudah dihapus</p>
        <button
            type="button"
            @click="openWorksheet(true)"
            class="mt-4 inline-flex h-9 items-center rounded-lg border px-4 text-xs font-semibold"
            :class="darkMode ? 'border-[#5F6B78] text-[#E8EDF2] hover:bg-[#1B232C]' : 'border-[#7D8995] text-[#17212B] hover:bg-[#F8FAFB]'"
        >
            Kembali ke Worksheet
        </button>
    </div>

    {{-- UI State: Success (Table + Mobile Cards + Empty States) --}}
    <div x-show="uiState === 'success'">
        {{-- Empty State: No Content at All --}}
        <div
            x-show="contents.length === 0"
            x-cloak
            data-state="empty"
            class="rounded-xl border px-6 py-12 text-center"
            :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
        >
            <p class="text-sm font-semibold">Belum ada konten</p>
            <p class="mt-1 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
                Mulai buat konten Video, Carousel, atau Singlepost untuk periode ini
            </p>
            <button
                type="button"
                @click="openCreate('Video')"
                class="mt-4 inline-flex h-9 items-center gap-1.5 rounded-lg px-4 text-xs font-semibold"
                :class="darkMode ? 'bg-[#8FB0D6] text-[#151B22]' : 'bg-[#3D5A80] text-white'"
            >
                <x-icon name="plus" class="size-3.5" />
                Buat Konten
            </button>
        </div>

        {{-- Empty State: Filtered Result Empty --}}
        <div
            x-show="contents.length > 0 && filteredContents.length === 0"
            x-cloak
            data-state="empty-filter"
            class="rounded-xl border px-6 py-10 text-center"
            :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
        >
            <p class="text-sm font-semibold">Tidak ada konten yang cocok dengan filter aktif</p>
            <p class="mt-1 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
                Coba ubah filter tipe, Apps, atau kata kunci pencarian
            </p>
            <button
                type="button"
                @click="resetFilters()"
                class="mt-3 text-xs font-semibold"
                :class="darkMode ? 'text-[#8FB0D6] hover:underline' : 'text-[#3D5A80] hover:underline'"
            >
                Reset Filter
            </button>
        </div>

        {{-- Desktop Table --}}
        <div
            x-show="filteredContents.length > 0"
            class="hidden overflow-hidden rounded-xl border lg:block"
            :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-xs">
                    <thead>
                        <tr
                            class="border-b text-[11px] font-semibold"
                            :class="darkMode ? 'border-[#26303A] bg-[#18212B] text-[#9AA6B2]' : 'border-[#E2E7EC] bg-[#F8FAFB] text-[#556270]'"
                        >
                            <th class="px-4 py-3">No &amp; Judul Konten</th>
                            <th class="px-3 py-3">Deadline</th>
                            <th class="px-3 py-3">Status Produksi</th>
                            <th class="px-3 py-3">Status Talent</th>
                            <th class="px-3 py-3">PIC Produksi &amp; Divisi</th>
                            <th class="px-3 py-3">Talent</th>
                            <th class="px-3 py-3">Link Hasil</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y" :class="darkMode ? 'divide-[#26303A]' : 'divide-[#E2E7EC]'">
                        <template x-for="item in paginatedContents" :key="item.id">
                            <tr
                                @click="openDetail(item.id)"
                                class="cursor-pointer transition-colors"
                                :class="darkMode ? 'hover:bg-[#1B232C]' : 'hover:bg-[#F8FAFB]'"
                            >
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-medium tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-text="item.code"></span>
                                        <span class="font-semibold" x-text="item.title"></span>
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[11px]" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
                                        <span x-text="optionLabel('apps', item.app)"></span>
                                        <span>·</span>
                                        <span x-text="item.type"></span>
                                        <template x-if="item.priority === 'priority:3'">
                                            <span class="font-semibold" :class="darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]'">· Urgent</span>
                                        </template>
                                        <template x-if="item.priority === 'priority:2'">
                                            <span>· Trend</span>
                                        </template>
                                        <template x-if="item.archived">
                                            <span>· Diarsipkan</span>
                                        </template>
                                    </div>
                                </td>

                                <td class="px-3 py-3 whitespace-nowrap tabular-nums">
                                    <p class="font-medium" x-text="item.upload_date ?? 'Belum ditetapkan'"></p>
                                    <p
                                        class="text-[11px]"
                                        :class="item.deadline_state === 'overdue'
                                            ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]')
                                            : (darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]')"
                                        x-text="item.upload_date ? item.deadline_note : ''"
                                    ></p>
                                </td>

                                <td
                                    class="px-3 py-3 whitespace-nowrap"
                                    @click.stop
                                >
                                    <template x-if="!item.archived">
                                        <div>
                                            <button
                                                type="button"
                                                @click.stop="toggleTableStatusMenu(item.id, $el)"
                                                :aria-expanded="tableStatusMenu.open && tableStatusMenu.contentId === item.id"
                                                aria-haspopup="listbox"
                                                aria-label="Ubah Status Produksi"
                                                class="group inline-flex flex-col items-start rounded-md px-1.5 py-1 -mx-1.5 -my-1 text-left transition-colors"
                                                :class="darkMode ? 'hover:bg-white/5' : 'hover:bg-black/5'"
                                            >
                                                <span class="inline-flex items-center gap-1 font-semibold">
                                                    <span
                                                        :class="{
                                                            'text-[#CF0F47]': !darkMode && productionStatusObj(item.production_status).semantic === 'danger',
                                                            'text-[#FF6B8E]': darkMode && productionStatusObj(item.production_status).semantic === 'danger',
                                                            'text-[#2F6F4F]': !darkMode && productionStatusObj(item.production_status).semantic === 'success',
                                                            'text-[#7CC49C]': darkMode && productionStatusObj(item.production_status).semantic === 'success',
                                                        }"
                                                        x-text="productionStatusObj(item.production_status).label"
                                                    ></span>
                                                    <x-icon name="chevron-down" class="size-3 text-tile-sub transition-transform duration-150" ::class="tableStatusMenu.open && tableStatusMenu.contentId === item.id ? 'rotate-180' : ''" />
                                                </span>
                                                <span class="mt-1 flex items-center gap-1" aria-hidden="true">
                                                    <template x-for="dot in 7" :key="dot">
                                                        <span
                                                            class="size-1.5 rounded-full"
                                                            :class="dot <= productionStatusObj(item.production_status).stage
                                                                ? (productionStatusObj(item.production_status).semantic === 'danger'
                                                                    ? (darkMode ? 'bg-[#FF6B8E]' : 'bg-[#CF0F47]')
                                                                    : (darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]'))
                                                                : (darkMode ? 'bg-[#26303A]' : 'bg-[#E2E7EC]')"
                                                        ></span>
                                                    </template>
                                                </span>
                                            </button>
                                        </div>
                                    </template>

                                    <template x-if="item.archived">
                                        <div>
                                            <p
                                                class="font-semibold"
                                                :class="{
                                                    'text-[#CF0F47]': !darkMode && productionStatusObj(item.production_status).semantic === 'danger',
                                                    'text-[#FF6B8E]': darkMode && productionStatusObj(item.production_status).semantic === 'danger',
                                                    'text-[#2F6F4F]': !darkMode && productionStatusObj(item.production_status).semantic === 'success',
                                                    'text-[#7CC49C]': darkMode && productionStatusObj(item.production_status).semantic === 'success',
                                                }"
                                                x-text="productionStatusObj(item.production_status).label"
                                            ></p>
                                            <div class="mt-1 flex items-center gap-1" aria-hidden="true">
                                                <template x-for="dot in 7" :key="dot">
                                                    <span
                                                        class="size-1.5 rounded-full"
                                                        :class="dot <= productionStatusObj(item.production_status).stage
                                                            ? (productionStatusObj(item.production_status).semantic === 'danger'
                                                                ? (darkMode ? 'bg-[#FF6B8E]' : 'bg-[#CF0F47]')
                                                                : (darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]'))
                                                            : (darkMode ? 'bg-[#26303A]' : 'bg-[#E2E7EC]')"
                                                    ></span>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </td>

                                <td class="px-3 py-3 whitespace-nowrap" x-text="optionLabel('talentStatuses', item.talent_status, 'Belum ditetapkan')"></td>

                                <td class="px-3 py-3 whitespace-nowrap">
                                    <p
                                        class="font-medium"
                                        :class="!editorObj(item.editor_account_id) || editorObj(item.editor_account_id)?.active === false ? 'text-tile-sub' : ''"
                                        x-text="editorObj(item.editor_account_id)?.fullname ?? 'Belum ditugaskan'"
                                    ></p>
                                    <p
                                        x-show="editorObj(item.editor_account_id)"
                                        class="mt-0.5 text-xs text-tile-sub"
                                        x-text="editorObj(item.editor_account_id)?.active === false
                                            ? `${editorObj(item.editor_account_id)?.division_name ?? 'Tanpa Divisi'} · Nonaktif`
                                            : (editorObj(item.editor_account_id)?.division_name ?? 'Tanpa Divisi')"
                                    ></p>
                                </td>

                                <td class="px-3 py-3 whitespace-nowrap" x-text="optionLabel('talentNames', item.talent_name)"></td>

                                <td class="px-3 py-3 whitespace-nowrap" @click.stop>
                                    <template x-if="item.link">
                                        <a
                                            :href="item.link"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 font-semibold hover:underline"
                                            :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'"
                                        >
                                            Buka
                                            <x-icon name="link" class="size-3" />
                                        </a>
                                    </template>
                                    <template x-if="!item.link">
                                        <span :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Belum ada</span>
                                    </template>
                                </td>

                                <td class="px-4 py-3 text-right whitespace-nowrap" @click.stop>
                                    <template x-if="!item.archived">
                                        <button
                                            type="button"
                                            @click="openEdit(item)"
                                            class="font-semibold hover:underline"
                                            :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'"
                                        >
                                            Edit
                                        </button>
                                    </template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Footer Pagination --}}
            <div
                class="flex items-center justify-between border-t px-4 py-3 text-xs"
                :class="darkMode ? 'border-tile-line text-[#9AA6B2]' : 'border-tile-line text-[#556270]'"
            >
                <span x-text="`Menampilkan ${paginatedContents.length} dari ${filteredContents.length} konten · Klik baris untuk membuka Detail Konten`"></span>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        :disabled="page <= 1"
                        @click="page = Math.max(1, page - 1)"
                        class="rounded-md border px-2.5 py-1 text-xs font-medium disabled:opacity-40"
                        :class="darkMode ? 'border-field-line text-[#E8EDF2]' : 'border-field-line text-[#17212B]'"
                    >
                        Sebelumnya
                    </button>
                    <span class="px-2 font-semibold tabular-nums" x-text="`${page} / ${totalPages}`"></span>
                    <button
                        type="button"
                        :disabled="page >= totalPages"
                        @click="page = Math.min(totalPages, page + 1)"
                        class="rounded-md border px-2.5 py-1 text-xs font-medium disabled:opacity-40"
                        :class="darkMode ? 'border-field-line text-[#E8EDF2]' : 'border-field-line text-[#17212B]'"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>

        {{-- Floating Status Produksi Popover for Desktop Table (rendered outside overflow container) --}}
        <template x-teleport="body">
            <div
                data-table-status-popover
                x-show="tableStatusMenu.open && activeTableStatusContent"
                x-cloak
                @click.stop
                @click.outside="closeTableStatusMenu()"
                @keydown.escape.window="closeTableStatusMenu()"
                :style="`top: ${tableStatusMenu.top}px; left: ${tableStatusMenu.left}px;`"
                x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150"
                x-transition:enter-start="opacity-0 scale-[0.96]"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-[0.96]"
                class="fixed z-50 w-56 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                :class="darkMode ? 'bg-[#141B23] text-[#E8EDF2]' : 'bg-white text-[#17212B]'"
                role="listbox"
                aria-label="Pilih Status Produksi"
            >
                <div class="space-y-0.5">
                    <template x-for="st in options.productionStatuses" :key="st.id">
                        <button
                            type="button"
                            role="option"
                            :aria-selected="activeTableStatusContent && activeTableStatusContent.production_status === st.id"
                            @click.stop="if (activeTableStatusContent) updateContentProductionStatus(activeTableStatusContent.id, st.id)"
                            class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                            :class="activeTableStatusContent && activeTableStatusContent.production_status === st.id
                                ? 'bg-tile font-medium'
                                : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                        >
                            <span class="flex size-4 items-center justify-center">
                                <x-icon name="check" x-show="activeTableStatusContent && activeTableStatusContent.production_status === st.id" class="size-3.5" aria-hidden="true" />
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
        </template>

        {{-- Mobile Responsive Cards --}}
        <div x-show="filteredContents.length > 0" class="space-y-3 lg:hidden">
            <template x-for="item in paginatedContents" :key="`m-${item.id}`">
                <article
                    @click="openDetail(item.id)"
                    class="cursor-pointer space-y-2 rounded-xl border p-4 transition-colors"
                    :class="darkMode ? 'border-tile-line bg-[#151B22]' : 'border-tile-line bg-white'"
                >
                    <div class="flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-semibold" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'" x-text="`${item.code} · ${optionLabel('apps', item.app)} · ${item.type}`"></span>
                        <div
                            class="relative"
                            @click.stop
                            @click.outside="if (openMenu === 'ws-m-status-' + item.id) openMenu = null"
                        >
                            <template x-if="!item.archived">
                                <div>
                                    <button
                                        type="button"
                                        @click.stop="toggleMenu('ws-m-status-' + item.id)"
                                        :aria-expanded="openMenu === 'ws-m-status-' + item.id"
                                        aria-haspopup="listbox"
                                        aria-label="Ubah Status Produksi"
                                        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 font-bold transition-colors"
                                        :class="[
                                            productionStatusObj(item.production_status).semantic === 'danger' || item.deadline_state === 'overdue'
                                                ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]')
                                                : (darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'),
                                            darkMode ? 'hover:bg-white/10' : 'hover:bg-black/5'
                                        ]"
                                    >
                                        <span x-text="productionStatusObj(item.production_status).label"></span>
                                        <x-icon name="chevron-down" class="size-3 transition-transform duration-150" ::class="openMenu === 'ws-m-status-' + item.id ? 'rotate-180' : ''" />
                                    </button>

                                    <div
                                        x-show="openMenu === 'ws-m-status-' + item.id"
                                        x-cloak
                                        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-right"
                                        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
                                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                        x-transition:leave="transition ease-in duration-100 origin-top-right"
                                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
                                        class="absolute right-0 z-40 mt-1.5 w-52 rounded-[10px] border border-tile-line p-[6px] shadow-[0_12px_32px_rgba(23,33,43,0.16)]"
                                        :class="darkMode ? 'bg-[#141B23]' : 'bg-white'"
                                        role="listbox"
                                        aria-label="Pilih Status Produksi"
                                    >
                                        <div class="space-y-0.5">
                                            <template x-for="st in options.productionStatuses" :key="st.id">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    :aria-selected="item.production_status === st.id"
                                                    @click.stop="updateContentProductionStatus(item.id, st.id)"
                                                    class="grid w-full grid-cols-[16px_minmax(0,1fr)_auto] items-center gap-2 rounded-[7px] px-2 py-[7px] text-left transition-colors"
                                                    :class="item.production_status === st.id
                                                        ? 'bg-tile font-medium'
                                                        : (darkMode ? 'text-[#E8EDF2] hover:bg-[#1B232C]' : 'text-[#17212B] hover:bg-[#F5F7FA]')"
                                                >
                                                    <span class="flex size-4 items-center justify-center">
                                                        <x-icon name="check" x-show="item.production_status === st.id" class="size-3.5" aria-hidden="true" />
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
                            </template>

                            <template x-if="item.archived">
                                <span
                                    class="font-bold"
                                    :class="productionStatusObj(item.production_status).semantic === 'danger' || item.deadline_state === 'overdue'
                                        ? (darkMode ? 'text-[#FF6B8E]' : 'text-[#CF0F47]')
                                        : (darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]')"
                                    x-text="productionStatusObj(item.production_status).label"
                                ></span>
                            </template>
                        </div>
                    </div>

                    <h2 class="text-sm font-bold" x-text="item.title"></h2>

                    <div class="space-y-1.5 text-xs" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span>PIC Produksi: <strong class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="editorObj(item.editor_account_id)?.fullname ?? 'Belum ditugaskan'"></strong></span>
                            <span
                                x-show="editorObj(item.editor_account_id)"
                                class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold"
                                :class="divisionBadgeClass(editorObj(item.editor_account_id)?.division_name)"
                                x-text="editorObj(item.editor_account_id)?.division_name ?? 'Tanpa Divisi'"
                            ></span>
                            <span
                                x-show="editorObj(item.editor_account_id)?.active === false"
                                class="inline-flex items-center rounded bg-[#FEF2F2] px-1.5 py-0.5 text-[10px] font-medium text-[#DC2626]"
                            >
                                Nonaktif
                            </span>
                        </div>
                        <p x-text="`Talent: ${optionLabel('talentNames', item.talent_name)} · Deadline: ${item.upload_date ?? 'Belum ditetapkan'}`"></p>
                    </div>

                    <div class="flex items-center justify-between border-t pt-2.5 text-xs" :class="darkMode ? 'border-tile-line' : 'border-tile-line'" @click.stop>
                        <template x-if="item.link">
                            <a :href="item.link" target="_blank" rel="noopener noreferrer" class="font-semibold" :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'">
                                Link Hasil: Buka
                            </a>
                        </template>
                        <template x-if="!item.link">
                            <span :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Link Hasil: Belum ada</span>
                        </template>
                        <template x-if="!item.archived">
                            <button type="button" @click="openEdit(item)" class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                                Edit
                            </button>
                        </template>
                    </div>
                </article>
            </template>
        </div>
    </div>
</div>
