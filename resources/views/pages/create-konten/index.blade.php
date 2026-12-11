@extends('layouts.dashboard')

@section('title', 'Create Konten')
@section('footer_name', 'CreativeDesk - Pengelolaan Produksi Konten SiMarsel')

@push('scripts')
    <script>
        (function () {
            var t = window.localStorage && window.localStorage.getItem('simarsel.createKonten.theme') === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', t);
        })();
    </script>
    @vite('resources/js/pages/create-konten/index.js')
@endpush

@section('page')
    <div
        x-data="createKonten"
        @keydown.escape.window="closeMenus()"
        :data-ck-theme="darkMode ? 'dark' : 'light'"
        class="min-w-0 transition-colors duration-200"
        :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
    >
        <div
            x-show="view === 'worksheet'"
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.worksheet')
        </div>

        <div
            x-show="view === 'form'"
            x-cloak
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.form')
        </div>

        <div
            x-show="view === 'detail'"
            x-cloak
            x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
        >
            @include('pages.create-konten.components.detail')
        </div>

        {{-- Popup info: ubah status ke Posted dari Worksheet/Detail mengisi tanggal tayang otomatis hari ini (SAV-41) --}}
        <div
            x-show="postedInfo.open"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click.self="closePostedInfo()"
            @keydown.escape.window="if (postedInfo.open) closePostedInfo()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-[#0F172A]/45 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ck-posted-info-title"
            aria-describedby="ck-posted-info-desc"
        >
            <div class="w-full max-w-sm rounded-2xl border border-tile-line p-5 shadow-xl" :class="darkMode ? 'bg-[#141B23] text-[#E8EDF2]' : 'bg-white text-[#17212B]'">
                <h3 id="ck-posted-info-title" class="text-base font-semibold">Status diubah ke Posted</h3>
                <p id="ck-posted-info-desc" class="mt-2 text-sm leading-relaxed" :class="darkMode ? 'text-[#CBD5E1]' : 'text-[#475569]'">
                    Tanggal tayang otomatis diisi hari ini:
                    <strong class="font-semibold" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'" x-text="readableDate(postedInfo.date)"></strong>.
                    Jika konten tayang di tanggal lain, ubah tanggalnya di form Edit Konten.
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        @click="editPostedDate()"
                        class="h-9 rounded-lg border border-tile-line px-3.5 text-xs font-semibold transition-colors"
                        :class="darkMode ? 'hover:bg-[#1B232C]' : 'hover:bg-[#F8FAFC]'"
                    >
                        Ubah di Edit Konten
                    </button>
                    <button
                        type="button"
                        @click="closePostedInfo()"
                        class="h-9 rounded-lg bg-[#3D5A80] px-4 text-xs font-semibold text-white transition-colors hover:bg-[#324B6B]"
                    >
                        Mengerti
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection
