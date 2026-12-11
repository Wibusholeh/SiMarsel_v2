{{-- Kontribusi PIC Produksi header (SAV-30): panel-level Divisi and PIC Produksi controls on top of the global filter. --}}
<div class="flex w-full flex-wrap items-center gap-2.5 sm:w-auto sm:gap-3">
    @foreach ([
        ['division', 'Divisi', 'Semua divisi', 'divisions', 'divisionId'],
        ['pic', 'PIC Produksi', 'Semua PIC Produksi', 'pics', 'picId'],
    ] as [$field, $label, $all, $list, $model])
        <label class="flex w-full min-w-0 items-center gap-2 text-xs font-semibold sm:w-auto" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
            <span class="shrink-0">{{ $label }}</span>
            <select
                data-contribution-{{ $field }}
                class="h-9 min-w-0 flex-1 rounded-lg border border-tile-line px-2.5 text-[13px] font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 sm:w-44 sm:flex-none"
                :class="darkMode
                    ? 'bg-[#18212B] text-[#E8EDF2] focus-visible:outline-[#8FB0D6]'
                    : 'bg-white text-[#17212B] focus-visible:outline-[#3D5A80]'"
                @change="filterBy({{ $field === 'division' ? "\$event.target.value === '' ? '' : Number(\$event.target.value)" : 'divisionId' }}, {{ $field === 'pic' ? "\$event.target.value === '' ? '' : Number(\$event.target.value)" : 'picId' }})"
            >
                <option value="" :selected="{{ $model }} === ''">{{ $all }}</option>
                <template x-for="option in {{ $list }}" :key="option.value">
                    <option :value="option.value" :selected="option.value === {{ $model }}" x-text="option.label + (option.isActive === false ? ' (nonaktif)' : '')"></option>
                </template>
            </select>
        </label>
    @endforeach
</div>
