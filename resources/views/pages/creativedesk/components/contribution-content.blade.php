{{--
    Kontribusi PIC Produksi (SAV-30): one row per PIC Produksi and content division from SAV-29.
    "Penugasan" and "Produksi selesai" are separate metrics with different definitions; they are never summed.
    Each metric cell carries the account, division and metric for the Worksheet drilldown (SAV-9); no link yet.
--}}
<div>
    <p class="border-b border-tile-line px-4 py-3 text-xs leading-5 sm:px-5" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        <span class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">Penugasan</span>: konten yang ditugaskan ke PIC pada periode ini.
        <span class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">Produksi selesai</span>: konten berstatus Posted dengan deadline upload pada periode ini. Dua angka ini berbeda dan tidak dijumlahkan.
    </p>

    {{-- Desktop table --}}
    <div class="hidden overflow-x-auto sm:block">
        <table class="w-full min-w-[40rem] text-sm">
            <thead class="border-b border-tile-line text-xs" :class="darkMode ? 'bg-[#18212B] text-[#9AA6B2]' : 'bg-[#F0F4F8] text-[#556270]'">
                <tr>
                    <th scope="col" class="px-5 py-3 text-left font-semibold">PIC Produksi</th>
                    <th scope="col" class="px-3 py-3 text-left font-semibold">Divisi</th>
                    <th scope="col" class="px-3 py-3 text-left font-semibold">Jumlah penugasan</th>
                    <th scope="col" class="px-5 py-3 text-left font-semibold">Jumlah produksi selesai</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-tile-line">
                <template x-for="row in rows" :key="row.key">
                    <tr :data-contribution-row="row.key" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                        <th scope="row" class="px-5 py-3 text-left font-bold" :class="!row.isActive && (darkMode ? 'font-semibold text-[#9AA6B2]' : 'font-semibold text-[#556270]')">
                            <span x-text="row.fullname"></span>
                            <span x-show="!row.isActive" class="font-normal"> · Nonaktif</span>
                        </th>
                        <td class="px-3 py-3">
                            <span x-show="row.division" class="inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold" :class="darkMode ? 'bg-[#1E2A38] text-[#8FB0D6]' : 'bg-[#E8EEF5] text-[#3D5A80]'" x-text="row.division?.name"></span>
                            <span x-show="!row.division" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">Divisi tidak tersedia</span>
                        </td>
                        @foreach ([['assigned', 'assigned', 'maxAssigned', 'px-3'], ['completed', 'completed', 'maxCompleted', 'px-5']] as [$metric, $prop, $max, $pad])
                            <td class="{{ $pad }} py-3" data-metric="{{ $metric }}" :data-account-id="row.accountId" :data-division-id="row.division?.id">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 text-right font-bold tabular-nums" :class="row.{{ $prop }} === 0 && (darkMode ? 'font-normal text-[#9AA6B2]' : 'font-normal text-[#556270]')" x-text="formatCount(row.{{ $prop }})"></span>
                                    <span class="h-1.5 w-24 rounded-full" :class="darkMode ? 'bg-[#18212B]' : 'bg-[#F0F4F8]'" aria-hidden="true">
                                        <span class="block h-1.5 rounded-full" :class="darkMode ? 'bg-[#8FB0D6]' : 'bg-[#3D5A80]'" :style="`width: ${barWidth(row.{{ $prop }}, {{ $max }})}%`"></span>
                                    </span>
                                </div>
                            </td>
                        @endforeach
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    {{-- Mobile compact list --}}
    <ul class="divide-y divide-tile-line sm:hidden">
        <template x-for="row in rows" :key="row.key">
            <li class="px-4 py-3" :data-contribution-row="row.key">
                <p class="text-sm font-bold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                    <span x-text="row.fullname"></span>
                    <span
                        class="font-normal"
                        :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'"
                        x-text="` · ${row.division?.name ?? 'Divisi tidak tersedia'}${row.isActive ? '' : ' · Nonaktif'}`"
                    ></span>
                </p>
                <p class="mt-1 text-xs tabular-nums" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
                    @foreach ([['assigned', 'Penugasan', 'assigned'], ['completed', 'Produksi selesai', 'completed']] as [$metric, $label, $prop])
                        @if (! $loop->first)<span aria-hidden="true"> · </span>@endif
                        <span data-metric="{{ $metric }}" :data-account-id="row.accountId" :data-division-id="row.division?.id" x-text="`{{ $label }} ${formatCount(row.{{ $prop }})}`"></span>
                    @endforeach
                </p>
            </li>
        </template>
    </ul>

    <div class="space-y-1 border-t border-tile-line px-4 py-3 text-xs tabular-nums sm:px-5" :class="darkMode ? 'text-[#9AA6B2]' : 'text-[#556270]'">
        <p x-show="assignedTotal !== null && completedTotal !== null" x-text="`Total penugasan ${formatCount(assignedTotal ?? 0)} · Total produksi selesai ${formatCount(completedTotal ?? 0)}`"></p>
        <p x-show="withoutHistory > 0" x-text="`${formatCount(withoutHistory)} konten belum punya riwayat penugasan, jadi tidak masuk Jumlah penugasan.`"></p>
        <p x-show="invalidEvents > 0" x-text="`${formatCount(invalidEvents)} penugasan tidak dikreditkan karena akun tidak ditemukan.`"></p>
    </div>
</div>
