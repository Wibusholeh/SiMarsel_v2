@extends('layouts.dashboard')

@section('title', 'Dashboard CreativeDesk')
@section('footer_name', 'CreativeDesk - Pengelolaan Produksi Konten SiMarsel')

@push('scripts')
    <script>
        (function () {
            var t = window.localStorage && window.localStorage.getItem('simarsel.createKonten.theme') === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', t);
        })();
    </script>
    @vite('resources/js/pages/creativedesk/dashboard.js')
@endpush

@section('page')
    <div
        x-data="creativeDeskDashboard(@js(now('Asia/Jakarta')->toDateString()))"
        :data-ck-theme="darkMode ? 'dark' : 'light'"
        class="min-w-0 space-y-6 transition-colors duration-200"
        :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'"
    >
        <header class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold" :class="darkMode ? 'text-[#8FB0D6]' : 'text-[#3D5A80]'">
                    CreativeDesk / Dashboard
                </p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight" :class="darkMode ? 'text-[#E8EDF2]' : 'text-[#17212B]'">
                    Dashboard
                </h1>
            </div>
        </header>

        @include('pages.creativedesk.components.filter-bar')

        @include('pages.creativedesk.components.panel', [
            'key' => 'kpi',
            'title' => 'Ringkasan KPI',
            'alpine' => 'creativeDeskTarget',
            'content' => 'pages.creativedesk.components.kpi-content',
            'emptyTitle' => 'Belum ada ringkasan KPI untuk filter ini.',
            'emptyText' => 'Target kalender dan realisasi belum tercatat pada filter terpilih.',
        ])

        <div class="grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            @include('pages.creativedesk.components.panel', [
                'key' => 'deadline',
                'title' => 'Perlu ditindak sekarang',
                'alpine' => 'creativeDeskDeadline',
                'content' => 'pages.creativedesk.components.deadline-content',
                'emptyTitle' => 'Belum ada data deadline untuk filter ini.',
                'emptyText' => 'Kategori deadline belum tersedia pada filter terpilih.',
            ])
            @include('pages.creativedesk.components.panel', [
                'key' => 'queue',
                'title' => 'Antrean produksi',
                'alpine' => 'creativeDeskQueue',
                'content' => 'pages.creativedesk.components.queue-content',
                'emptyTitle' => 'Belum ada data antrean produksi untuk filter ini.',
                'emptyText' => 'Kelompok antrean produksi belum tersedia pada filter terpilih.',
            ])
        </div>

        @include('pages.creativedesk.components.panel', [
            'key' => 'target',
            'title' => 'Target & capaian',
            'alpine' => 'creativeDeskTarget',
            'header' => 'pages.creativedesk.components.target-header',
            'content' => 'pages.creativedesk.components.target-content',
            'emptyTitle' => 'Belum ada target dan capaian untuk filter ini.',
            'emptyText' => 'Target kalender maupun target KPI individu belum tersedia pada filter terpilih.',
        ])
        @include('pages.creativedesk.components.panel', [
            'key' => 'contribution',
            'title' => 'Kontribusi PIC Produksi',
            'alpine' => 'creativeDeskContribution',
            'header' => 'pages.creativedesk.components.contribution-header',
            'content' => 'pages.creativedesk.components.contribution-content',
            'emptyTitle' => 'Belum ada kontribusi PIC Produksi untuk filter ini.',
            'emptyText' => 'Tidak ada penugasan maupun produksi selesai pada filter terpilih.',
        ])
    </div>
@endsection
