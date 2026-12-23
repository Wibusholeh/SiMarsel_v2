@extends('layouts.dashboard')

@section('title', 'Tasklist')
@push('scripts')
    @vite('resources/js/pages/tasks/index.js')
@endpush

@php
    $card = 'rounded-panel border border-line bg-surface shadow-sm';
    $button = 'inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $primaryButton = 'inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50';
    $badge = 'inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap';
@endphp

@section('page')
    <div x-data="tasklist" class="min-w-0">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight text-ink">Tasklist</h1>
                <p class="mt-0.5 hidden text-sm text-muted sm:block">Pantau dan kelola tugas berdasarkan status, prioritas, dan deadline.</p>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted" data-role-access>
                    <span class="{{ $badge }} bg-primary-soft text-primary" x-text="roleAccess.label"></span>
                    <span x-text="roleAccess.text"></span>
                </p>
            </div>

            <button x-show="canCreate" x-cloak type="button" class="{{ $primaryButton }}" @click="createOpen = true">
                <x-icon name="plus" class="size-4" />
                Buat Tugas
            </button>
        </header>

        @include('pages.tasks.components.backend-notice')

        <div x-show="canManageCategories" x-cloak class="mt-3 flex gap-2" role="tablist" aria-label="Bagian Tasklist">
            <button type="button" role="tab" class="{{ $button }}" :class="section === 'tasks' && 'bg-primary-soft! text-primary!'" :aria-selected="section === 'tasks'" @click="section = 'tasks'">Tugas</button>
            <button type="button" role="tab" class="{{ $button }}" :class="section === 'categories' && 'bg-primary-soft! text-primary!'" :aria-selected="section === 'categories'" @click="section = 'categories'">Master Kategori</button>
        </div>

        <div x-show="section === 'tasks'">

        @include('pages.tasks.components.task-summary')

        <section class="{{ $card }} mt-3 p-2.5 sm:p-3" aria-label="Tampilan dan filter tugas">
            @include('pages.tasks.components.task-filter')
        </section>

        <div class="mt-3">
            <div x-show="view === 'board'" x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-board')</div>
            <div x-show="view === 'table'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-table')</div>
            <div x-show="view === 'timeline'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-timeline')</div>
            <div x-show="view === 'calendar'" x-cloak x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-200" x-transition:enter-start="opacity-0 translate-y-1.5" x-transition:enter-end="opacity-100 translate-y-0">@include('pages.tasks.components.task-calendar')</div>
        </div>

        </div>

        <div x-show="section === 'categories'" x-cloak class="mt-3">
            @include('pages.tasks.components.task-categories')
        </div>

        @include('pages.tasks.components.task-detail')
        @include('pages.tasks.components.task-create-modal')
    </div>
@endsection
