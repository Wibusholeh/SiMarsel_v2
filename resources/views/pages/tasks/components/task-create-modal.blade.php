{{-- Create Task (TASK-02): hanya untuk Admin dan Manajer. --}}
@php
    $labelClass = 'mb-1.5 block text-xs font-semibold text-label';
    $inputClass = 'h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:bg-soft disabled:text-muted';
    $errorClass = 'mt-1.5 text-xs text-red-600';
    $helperClass = 'mt-1.5 text-xs text-muted';
    $required = '<span class="text-red-500" aria-hidden="true">*</span>';
@endphp

<div x-data="taskCreateForm" x-show="createOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="create-task-title"
    @keydown.escape.window="createOpen && !saving && (createOpen = false)">
    <div x-show="createOpen" x-transition.opacity class="absolute inset-0 bg-slate-900/50" @click="!saving && (createOpen = false)"></div>

    <div x-show="createOpen" x-transition class="relative max-h-[calc(100vh-2rem)] w-full max-w-2xl overflow-y-auto rounded-panel border border-line bg-surface p-5 shadow-lg">
        <h2 id="create-task-title" class="text-base font-semibold text-ink">Buat Tugas</h2>
        <p class="mt-1 text-sm text-muted">Buat tugas baru dan tentukan penanggung jawabnya. Pembuat tugas dicatat otomatis dari akun Anda.</p>

        <form class="mt-5 flex flex-col gap-5" novalidate @submit.prevent="submit()">
            {{-- Informasi pekerjaan --}}
            <fieldset class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-xs font-bold tracking-wide text-label uppercase">Informasi Pekerjaan</legend>

                <div class="sm:col-span-2">
                    <label for="create-task-title-input" class="{{ $labelClass }}">Judul Tugas {!! $required !!}</label>
                    <input id="create-task-title-input" x-ref="createTitle" type="text" x-model="form.title" maxlength="150" placeholder="Contoh: Desain banner promo Oktober"
                        class="{{ $inputClass }}" :class="errors.title && 'border-red-500!'" @input="errors.title = null">
                    <p x-show="errors.title" x-text="errors.title" class="{{ $errorClass }}"></p>
                </div>

                <div class="sm:col-span-2">
                    <label for="create-task-description" class="{{ $labelClass }}">Deskripsi</label>
                    <textarea id="create-task-description" x-model="form.description" rows="3" maxlength="5000" placeholder="Jelaskan kebutuhan dan hasil yang diharapkan"
                        class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"></textarea>
                </div>

                <div class="sm:col-span-2">
                    <label for="create-task-category" class="{{ $labelClass }}">Kategori Pekerjaan {!! $required !!}</label>
                    <select id="create-task-category" x-model="form.category_id" class="{{ $inputClass }}" :class="errors.category_id && 'border-red-500!'" :disabled="optionsState !== 'ready'" @change="errors.category_id = null">
                        <option value="">Pilih kategori</option>
                        <template x-for="category in categories" :key="category.id">
                            <option :value="category.id" x-text="category.name"></option>
                        </template>
                    </select>
                    <p class="{{ $helperClass }}">Pilih kategori berdasarkan hasil utama pekerjaan yang ditugaskan.</p>
                    <p x-show="selectedCategory?.description" class="{{ $helperClass }}" x-text="selectedCategory?.description"></p>
                    <p x-show="optionsState === 'ready' && !categories.length" class="{{ $helperClass }}">Belum ada kategori pekerjaan.</p>
                    <p x-show="errors.category_id" x-text="errors.category_id" class="{{ $errorClass }}"></p>
                </div>

                <div x-show="needsOtherDescription" class="sm:col-span-2">
                    <label for="create-task-category-other" class="{{ $labelClass }}">Keterangan Jenis Pekerjaan {!! $required !!}</label>
                    <input id="create-task-category-other" type="text" x-model="form.category_other_description" maxlength="1000" class="{{ $inputClass }}" :class="errors.category_other_description && 'border-red-500!'" @input="errors.category_other_description = null">
                    <p x-show="errors.category_other_description" x-text="errors.category_other_description" class="{{ $errorClass }}"></p>
                </div>

                <div>
                    <label for="create-task-platform" class="{{ $labelClass }}">Platform</label>
                    <select id="create-task-platform" x-model="form.platform_id" class="{{ $inputClass }}" :disabled="optionsState !== 'ready'">
                        <option value="">Tidak terkait platform</option>
                        <template x-for="platform in platforms" :key="platform.id">
                            <option :value="platform.id" x-text="platform.name"></option>
                        </template>
                    </select>
                    <p class="{{ $helperClass }}">Isi apabila tugas terkait platform tertentu.</p>
                </div>

                <div>
                    <label for="create-task-priority" class="{{ $labelClass }}">Prioritas {!! $required !!}</label>
                    <select id="create-task-priority" x-model="form.priority" class="{{ $inputClass }}">
                        <template x-for="priority in taskPriorities" :key="priority.key">
                            <option :value="priority.key" x-text="priority.label" :selected="form.priority === priority.key"></option>
                        </template>
                    </select>
                </div>
            </fieldset>

            {{-- Penugasan --}}
            <fieldset class="grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
                <legend class="mb-3 text-xs font-bold tracking-wide text-label uppercase">Penugasan</legend>

                <div>
                    <label for="create-task-division" class="{{ $labelClass }}">Target Divisi {!! $required !!}</label>
                    <select id="create-task-division" x-model="form.division_id" class="{{ $inputClass }}" :class="errors.division_id && 'border-red-500!'" :disabled="optionsState !== 'ready' || creatableDivisions.length === 1" @change="errors.division_id = null">
                        <option value="">Pilih divisi</option>
                        <template x-for="division in creatableDivisions" :key="division.id">
                            <option :value="division.id" x-text="division.name"></option>
                        </template>
                    </select>
                    <p x-show="!errors.division_id" class="{{ $helperClass }}"
                        :class="optionsState === 'ready' && !creatableDivisions.length && 'text-amber-800'"
                        x-text="creatableDivisions.length > 1 ? 'Pilih divisi tujuan tugas.' : (creatableDivisions.length ? 'Tugas dibuat untuk divisi yang Anda kelola.' : 'Akun Anda belum memiliki divisi. Hubungi Admin untuk menetapkan divisi.')"></p>
                    <p x-show="errors.division_id" x-text="errors.division_id" class="{{ $errorClass }}"></p>
                </div>

                <div class="sm:col-span-2" role="group" aria-labelledby="create-task-pic-label">
                    <span id="create-task-pic-label" class="{{ $labelClass }}">PIC <span class="font-normal">(dapat lebih dari satu)</span></span>
                    <p x-show="assigneeState !== 'ready'" class="{{ $helperClass }}" x-text="{ idle: 'Memuat pilihan…', loading: 'Memuat pilihan…', error: 'Pilihan gagal dimuat', empty: 'Belum ada akun yang dapat menjadi PIC' }[assigneeState]"></p>
                    <div x-show="assigneeState === 'ready'" class="max-h-44 divide-y divide-line overflow-y-auto rounded-lg border" :class="errors.pic_ids ? 'border-red-500' : 'border-line'">
                        <template x-for="person in assignees" :key="person.id">
                            <label class="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm hover:bg-soft">
                                <input type="checkbox" class="accent-primary" :checked="form.pic_ids.includes(person.id)" :disabled="picDisabled(person.id)" @change="togglePic(person.id)">
                                <span class="min-w-0 flex-1 truncate font-medium text-ink" x-text="person.fullname"></span>
                                <span class="shrink-0 text-xs text-muted" x-text="person.division?.name ?? 'Tanpa divisi'"></span>
                            </label>
                        </template>
                    </div>
                    <p x-show="errors.pic_ids" x-text="errors.pic_ids" class="{{ $errorClass }}"></p>
                </div>

                <div>
                    <label for="create-task-start" class="{{ $labelClass }}">Tanggal Mulai</label>
                    <input id="create-task-start" type="date" x-model="form.start_date" class="{{ $inputClass }}">
                </div>

                <div>
                    <label for="create-task-deadline" class="{{ $labelClass }}">Deadline</label>
                    <input id="create-task-deadline" type="date" x-model="form.deadline" class="{{ $inputClass }}" :class="errors.deadline && 'border-red-500!'" @input="errors.deadline = null">
                    <p x-show="errors.deadline" x-text="errors.deadline" class="{{ $errorClass }}"></p>
                </div>
            </fieldset>

            <div x-show="optionsState === 'loading'" class="rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status">Memuat pilihan divisi, kategori, dan PIC…</div>
            <div x-show="optionsState === 'error'" class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" role="alert">
                <span x-text="optionsError"></span>
                <button type="button" class="shrink-0 font-semibold underline" @click="loadOptions()">Coba Lagi</button>
            </div>

            <p x-show="formError" x-text="formError" class="rounded-lg border px-3 py-2 text-xs" role="alert"
                :class="formPending ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-red-200 bg-red-50 text-red-700'"></p>

            <div class="flex flex-col-reverse gap-2 border-t border-line pt-4 sm:flex-row sm:justify-end">
                <button type="button" class="{{ $button }}" :disabled="saving" @click="createOpen = false">Batal</button>
                <button type="submit" class="{{ $primaryButton }}" :disabled="saving || optionsState !== 'ready'">
                    <span x-text="saving ? 'Menyimpan…' : 'Simpan Tugas'">Simpan Tugas</span>
                </button>
            </div>
        </form>
    </div>
</div>
