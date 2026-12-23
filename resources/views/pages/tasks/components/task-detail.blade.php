{{-- Panel detail tugas (TASK-03 s.d. TASK-08, diskusi TASK-16). Data diambil berdasarkan ID tugas. --}}
@php
    $labelClass = 'mb-1.5 block text-xs font-semibold text-label';
    $inputClass = 'h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:bg-soft';
    $textareaClass = 'w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink placeholder:text-label focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none';
    $errorClass = 'mt-1.5 text-xs text-red-600';
    $sectionTitle = 'text-sm font-semibold text-ink';
    $dt = 'text-xs font-semibold text-label';
    $dd = 'mt-0.5 text-sm text-ink';
    $empty = 'italic text-muted';
@endphp

<div x-data="taskDetail" x-show="detailId !== null" x-cloak class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="task-detail-title" @keydown.escape.window="detailId !== null && closeTask()">
    <div x-show="detailId !== null" x-transition.opacity class="absolute inset-0 bg-slate-900/50" @click="closeTask()"></div>

    <aside x-show="detailId !== null" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
        class="absolute inset-y-0 right-0 flex w-full max-w-2xl flex-col bg-surface shadow-2xl">
        <div class="flex items-center justify-between border-b border-line px-5 py-3">
            <p class="text-xs font-semibold text-label">Detail Tugas <span x-show="task" x-text="`#${task?.id}`"></span></p>
            <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-soft hover:text-ink" @click="closeTask()" aria-label="Tutup detail">
                <x-icon name="close" class="size-4" />
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-5">
            {{-- Kondisi selain data siap --}}
            <div x-show="state === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Memuat detail">
                <div class="h-6 w-2/3 rounded bg-soft"></div>
                <div class="h-4 w-1/3 rounded bg-soft"></div>
                <div class="mt-4 h-40 rounded-lg bg-soft"></div>
            </div>

            <div x-show="state === 'unavailable'" x-cloak>
                @include('pages.tasks.components.pending', ['text' => 'Detail tugas diambil dari API detail tugas yang belum tersedia.'])
            </div>

            <div x-show="['not_found', 'forbidden', 'error'].includes(state)" x-cloak class="flex flex-col items-center gap-2 rounded-lg border border-line bg-soft px-4 py-12 text-center" role="alert">
                <x-icon name="alert" class="size-6 text-label" />
                <p class="text-sm font-semibold text-ink" x-text="{ not_found: 'Tugas tidak ditemukan', forbidden: 'Akses ditolak', error: 'Detail gagal dimuat' }[state]"></p>
                <p class="text-sm text-muted" x-text="message"></p>
                <button x-show="state === 'error'" type="button" class="{{ $button }} mt-2" @click="reload()">Coba Lagi</button>
            </div>

            <template x-if="state === 'ready' && task">
                <div class="flex flex-col gap-6">
                    {{-- Informasi utama dan aksi: judul, status, prioritas, deadline, PIC, tombol workflow --}}
                    <header class="flex flex-col gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5" x-show="isOverdue(task)">
                                <span x-show="isOverdue(task)" class="{{ $badge }} bg-red-50 text-red-700">Terlambat</span>
                            </div>
                            <h2 id="task-detail-title" class="mt-1.5 text-xl font-bold break-words text-ink" x-text="task.title"></h2>
                            <p class="mt-0.5 text-sm text-muted"><span x-text="task.division?.name ?? '-'"></span> · <span x-text="task.category?.name ?? 'Tanpa kategori'"></span></p>
                        </div>

                        <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-4" data-testid="detail-key-facts">
                            <div class="bg-surface px-3 py-2.5">
                                <dt class="{{ $dt }}">Status</dt>
                                <dd class="mt-1"><span class="{{ $badge }}" :class="statusOf(task.status).badge" x-text="statusOf(task.status).label"></span></dd>
                            </div>
                            <div class="bg-surface px-3 py-2.5">
                                <dt class="{{ $dt }}">Prioritas</dt>
                                <dd class="mt-1"><span class="{{ $badge }}" :class="priorityOf(task.priority).badge" x-text="priorityOf(task.priority).label"></span></dd>
                            </div>
                            <div class="bg-surface px-3 py-2.5">
                                <dt class="{{ $dt }}">Deadline</dt>
                                <dd class="mt-1 text-sm" :class="!task.deadline ? @js($empty) : (isOverdue(task) ? 'font-semibold text-red-700' : 'font-semibold text-ink')" x-text="task.deadline ? formatDate(task.deadline) : 'Tanpa deadline'"></dd>
                            </div>
                            <div class="min-w-0 bg-surface px-3 py-2.5">
                                <dt class="{{ $dt }}">PIC</dt>
                                <dd class="mt-1 truncate text-sm" :class="task.pics?.length ? 'font-semibold text-ink' : @js($empty)" x-text="picNames(task) || 'Belum ada PIC'" :title="picNames(task)"></dd>
                            </div>
                        </dl>

                        <div class="flex flex-wrap gap-2">
                            <template x-for="transition in transitions" :key="transition.to">
                                <button type="button"
                                    class="{{ $button }}"
                                    :class="transition.review === 'revision' ? 'border-amber-300! text-amber-800!' : (transition.review === 'approve' || transition.to === 'done' ? 'border-primary! bg-primary! text-white! hover:bg-primary-hover!' : '')"
                                    :disabled="acting !== null"
                                    @click="runTransition(transition)">
                                    <span x-text="acting === transition.to ? 'Menyimpan…' : transition.label"></span>
                                </button>
                            </template>
                            <button x-show="canEditThis && !editing" type="button" class="{{ $button }}" @click="startEdit()">Ubah Tugas</button>
                            <button x-show="task.can_delete === true && !confirmingDelete" type="button" class="{{ $button }} border-red-200! text-red-700!" @click="confirmingDelete = true">Hapus Tugas</button>
                            <p x-show="!transitions.length && task.status !== 'done' && !isReadOnlyThis" class="self-center text-xs text-muted">
                                Tidak ada perubahan status yang dapat Anda lakukan pada tahap ini.
                            </p>
                        </div>

                        <p x-show="isReadOnlyThis" class="rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" role="status" data-read-only-notice>
                            <span class="font-semibold text-ink">Hanya lihat.</span> Anda dapat melihat tugas ini, tetapi tidak memiliki kewenangan untuk mengubahnya.
                        </p>

                        <div x-show="confirmingDelete" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-3" role="alertdialog" aria-label="Konfirmasi hapus tugas">
                            <p class="text-sm font-semibold text-red-800">Hapus tugas ini?</p>
                            <p class="mt-0.5 text-xs text-red-700">Tugas hilang dari Tasklist, sedangkan histori tetap tersimpan.</p>
                            <div class="mt-3 flex justify-end gap-2">
                                <button type="button" class="{{ $button }}" :disabled="deleting" @click="confirmingDelete = false">Batal</button>
                                <button type="button" class="{{ $button }} border-red-600! bg-red-600! text-white! hover:bg-red-700!" :disabled="deleting" @click="removeTask()" x-text="deleting ? 'Menghapus…' : 'Ya, Hapus'"></button>
                            </div>
                        </div>
                    </header>

                    {{-- Keputusan review (TASK-07) --}}
                    <section x-show="reviewMode" x-cloak class="rounded-lg border p-4" :class="reviewMode === 'revision' ? 'border-amber-200 bg-amber-50/60' : 'border-primary/30 bg-primary-soft'">
                        <h3 class="{{ $sectionTitle }}" x-text="reviewMode === 'revision' ? 'Minta Revisi' : 'Setujui Tugas'"></h3>
                        <p class="mt-1 text-xs text-muted" x-text="reviewMode === 'revision' ? 'Tugas kembali ke On Process. Jelaskan apa yang perlu diperbaiki PIC.' : 'Tugas akan ditandai Done dan waktu penyelesaian dicatat.'"></p>
                        <label for="review-note" class="{{ $labelClass }} mt-3">Catatan <span x-show="reviewMode === 'revision'" class="text-red-500">*</span><span x-show="reviewMode !== 'revision'">(opsional)</span></label>
                        <textarea id="review-note" x-ref="reviewNote" x-model="reviewNote" rows="3" class="{{ $textareaClass }}" @input="reviewError = ''" maxlength="2000"
                            :placeholder="reviewMode === 'revision' ? 'Contoh: lampirkan versi final desain dan perbaiki ukuran banner.' : 'Catatan untuk PIC'"></textarea>
                        <p x-show="reviewError" x-text="reviewError" class="{{ $errorClass }}"></p>
                        <div class="mt-3 flex justify-end gap-2">
                            <button type="button" class="{{ $button }}" :disabled="acting !== null" @click="reviewMode = null">Batal</button>
                            <button type="button" class="{{ $primaryButton }}" :disabled="acting !== null" @click="submitReview()"
                                x-text="acting ? 'Menyimpan…' : (reviewMode === 'revision' ? 'Kirim Revisi' : 'Setujui')"></button>
                        </div>
                    </section>

                    {{-- Catatan review terakhir untuk PIC --}}
                    <section x-show="task.last_review" class="rounded-lg border p-4" :class="task.last_review?.decision === 'revision' ? 'border-amber-200 bg-amber-50/60' : 'border-line bg-soft'">
                        <h3 class="{{ $sectionTitle }}" x-text="task.last_review?.decision === 'revision' ? 'Catatan Revisi Terakhir' : 'Hasil Review Terakhir'"></h3>
                        <p class="mt-1 text-sm text-ink" x-text="task.last_review?.note || 'Tanpa catatan.'"></p>
                        <p class="mt-1 text-xs text-muted"><span x-text="task.last_review?.reviewer?.fullname ?? '-'"></span> · <span x-text="formatDateTime(task.last_review?.created_at)"></span></p>
                    </section>

                    {{-- Informasi tugas / form edit (TASK-03) --}}
                    <section>
                        <h3 class="{{ $sectionTitle }}">Informasi Tugas</h3>

                        <dl x-show="!editing" class="mt-3 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <dt class="{{ $dt }}">Deskripsi</dt>
                                <dd class="{{ $dd }} whitespace-pre-line" :class="!task.description && @js($empty)" x-text="task.description || 'Belum ada deskripsi.'"></dd>
                            </div>
                            <div><dt class="{{ $dt }}">Kategori Pekerjaan</dt><dd class="{{ $dd }}" :class="!task.category && @js($empty)" x-text="task.category?.name ?? 'Belum ditentukan'"></dd></div>
                            <div x-show="task.category_other_description"><dt class="{{ $dt }}">Keterangan Jenis Pekerjaan</dt><dd class="{{ $dd }} break-words" x-text="task.category_other_description"></dd></div>
                            <div><dt class="{{ $dt }}">Divisi</dt><dd class="{{ $dd }}" x-text="task.division?.name ?? '-'"></dd></div>
                            <div><dt class="{{ $dt }}">Platform</dt><dd class="{{ $dd }}" :class="!task.platform && @js($empty)" x-text="task.platform?.name ?? 'Tidak terkait platform'"></dd></div>
                            <div><dt class="{{ $dt }}">Tanggal Mulai</dt><dd class="{{ $dd }}" :class="!task.start_date && @js($empty)" x-text="task.start_date ? formatDate(task.start_date) : 'Belum ditentukan'"></dd></div>
                            <div><dt class="{{ $dt }}">Dibuat oleh</dt><dd class="{{ $dd }}"><span x-text="task.creator?.fullname ?? '-'"></span> <span class="text-muted" x-show="task.created_at" x-text="`· ${formatDateTime(task.created_at)}`"></span></dd></div>
                            <div x-show="task.completed_at"><dt class="{{ $dt }}">Selesai</dt><dd class="{{ $dd }}" x-text="formatDateTime(task.completed_at)"></dd></div>
                        </dl>

                        <form x-show="editing" x-cloak class="mt-3 grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="saveEdit()">
                            <div x-show="editOptionsState === 'loading'" class="h-9 animate-pulse rounded-lg bg-soft sm:col-span-2" aria-label="Memuat pilihan edit"></div>
                            <div x-show="editOptionsState === 'error'" class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2" role="alert">
                                <span x-text="editOptionsError"></span>
                                <button type="button" class="shrink-0 font-semibold underline" @click="startEdit()">Coba lagi</button>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="edit-title" class="{{ $labelClass }}">Judul Tugas <span class="text-red-500">*</span></label>
                                <input id="edit-title" type="text" x-model="editForm.title" maxlength="150" class="{{ $inputClass }}" :disabled="!isFieldEditable('title')" :class="editErrors.title && 'border-red-500!'" @input="editErrors.title = null">
                                <p x-show="editErrors.title" x-text="editErrors.title" class="{{ $errorClass }}"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="edit-description" class="{{ $labelClass }}">Deskripsi</label>
                                <textarea id="edit-description" x-model="editForm.description" rows="4" class="{{ $textareaClass }}" :disabled="!isFieldEditable('description')"></textarea>
                            </div>
                            <div>
                                <label for="edit-category" class="{{ $labelClass }}">Kategori Pekerjaan</label>
                                <select id="edit-category" x-model="editForm.category_id" class="{{ $inputClass }}" :disabled="editOptionsState !== 'ready' || !isFieldEditable('category_id')">
                                    <option value="">Pilih kategori</option>
                                    <template x-for="category in editCategories" :key="category.id">
                                        <option :value="category.id" x-text="category.name" :selected="String(editForm.category_id) === String(category.id)"></option>
                                    </template>
                                </select>
                                <p class="mt-1.5 text-xs text-muted">Pilih kategori berdasarkan hasil utama pekerjaan yang ditugaskan.</p>
                                <p x-show="editCategory?.description" class="mt-1 text-xs text-muted" x-text="editCategory?.description"></p>
                                <p x-show="editErrors.category_id" x-text="editErrors.category_id" class="{{ $errorClass }}"></p>
                            </div>
                            <div x-show="editCategory?.code === 'lainnya'">
                                <label for="edit-category-other" class="{{ $labelClass }}">Keterangan Jenis Pekerjaan <span class="text-red-500">*</span></label>
                                <input id="edit-category-other" type="text" x-model="editForm.category_other_description" maxlength="1000" class="{{ $inputClass }}" :disabled="!isFieldEditable('category_other_description')" :class="editErrors.category_other_description && 'border-red-500!'" @input="editErrors.category_other_description = null">
                                <p x-show="editErrors.category_other_description" x-text="editErrors.category_other_description" class="{{ $errorClass }}"></p>
                            </div>
                            <div>
                                <label for="edit-platform" class="{{ $labelClass }}">Platform</label>
                                <select id="edit-platform" x-model="editForm.platform_id" class="{{ $inputClass }}" :disabled="editOptionsState !== 'ready' || !isFieldEditable('platform_id')">
                                    <option value="">Tidak terkait platform</option>
                                    <template x-for="platform in editPlatforms" :key="platform.id">
                                        <option :value="platform.id" x-text="platform.name" :selected="String(editForm.platform_id) === String(platform.id)"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label for="edit-priority" class="{{ $labelClass }}">Prioritas</label>
                                <select id="edit-priority" x-model="editForm.priority" class="{{ $inputClass }}" :disabled="!isFieldEditable('priority')">
                                    <template x-for="priority in priorities" :key="priority.key">
                                        <option :value="priority.key" x-text="priority.label" :selected="editForm.priority === priority.key"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="edit-start" class="{{ $labelClass }}">Tanggal Mulai</label>
                                    <input id="edit-start" type="date" x-model="editForm.start_date" class="{{ $inputClass }}" :disabled="!isFieldEditable('start_date')">
                                </div>
                                <div>
                                    <label for="edit-deadline" class="{{ $labelClass }}">Deadline</label>
                                    <input id="edit-deadline" type="date" x-model="editForm.deadline" class="{{ $inputClass }}" :disabled="!isFieldEditable('deadline')" :class="editErrors.deadline && 'border-red-500!'" @input="editErrors.deadline = null">
                                </div>
                                <p x-show="editErrors.deadline" x-text="editErrors.deadline" class="{{ $errorClass }} col-span-2 mt-0"></p>
                            </div>
                            <p class="text-xs text-muted sm:col-span-2">Divisi dan PIC diubah melalui bagian Penanggung Jawab; status melalui tombol workflow.</p>
                            <div class="flex justify-end gap-2 border-t border-line pt-4 sm:col-span-2">
                                <button type="button" class="{{ $button }}" :disabled="saving" @click="editing = false">Batal</button>
                                <button type="submit" class="{{ $primaryButton }}" :disabled="saving || editOptionsState !== 'ready'" x-text="saving ? 'Menyimpan…' : 'Simpan Perubahan'"></button>
                            </div>
                        </form>
                    </section>

                    {{-- Penanggung jawab (TASK-04) --}}
                    <section>
                        <h3 class="{{ $sectionTitle }}">Penanggung Jawab</h3>
                        <div class="mt-3 flex flex-col gap-3 rounded-lg border border-line p-4">
                            <div class="flex items-center justify-between gap-3">
                                <span class="inline-flex items-center gap-2 text-sm">
                                    <x-icon name="user" class="size-4 text-label" />
                                    <span :class="task.pics?.length ? 'font-semibold text-ink' : @js($empty)" x-text="picNames(task) || 'Belum ada PIC'"></span>
                                </span>
                                <button x-show="canAssignThis && assigneeState === 'idle'" type="button" class="{{ $button }}" @click="openAssign()" x-text="task.pics?.length ? 'Atur / Teruskan PIC' : 'Tetapkan PIC'"></button>
                            </div>
                            <p x-show="!canAssignThis && task.status !== 'done'" class="text-xs text-muted" x-text="assignment.reason"></p>

                            <div x-show="assigneeState !== 'idle'" x-cloak class="flex flex-col gap-3 border-t border-line pt-3">
                                <div x-show="assigneeState === 'loading'" class="h-9 animate-pulse rounded-lg bg-soft"></div>
                                <p x-show="assigneeState === 'error'" class="text-xs text-red-600" role="alert" x-text="assignmentError"></p>
                                <template x-if="assigneeState === 'ready'">
                                    <form class="flex flex-col gap-3" @submit.prevent="saveAssign()">
                                        <div x-show="canChangeAssignmentDivision">
                                            <label for="assign-division" class="{{ $labelClass }}">Divisi tujuan</label>
                                            <select id="assign-division" x-model="assignForm.division_id" class="{{ $inputClass }}">
                                                <template x-for="division in assignmentDivisions" :key="division.id">
                                                    <option :value="String(division.id)" x-text="division.name"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <p x-show="!canChangeAssignmentDivision" class="text-xs text-muted">
                                            Divisi: <span class="font-semibold text-ink" x-text="task.division?.name"></span>
                                        </p>
                                        <div role="group" aria-labelledby="assign-pic-label">
                                            <span id="assign-pic-label" class="{{ $labelClass }}">PIC aktif <span class="font-normal">(dapat lebih dari satu)</span></span>
                                            <div class="max-h-44 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                                                <template x-for="person in assignmentPics" :key="person.id">
                                                    <label class="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm hover:bg-soft">
                                                        <input type="checkbox" class="accent-primary" :checked="assignForm.pic_ids.includes(person.id)" :disabled="assignPicDisabled(person.id)" @change="toggleAssignPic(person.id)">
                                                        <span class="min-w-0 flex-1 truncate font-medium text-ink" x-text="person.fullname"></span>
                                                        <span class="shrink-0 text-xs text-muted" x-text="person.division?.name ?? 'Tanpa divisi'"></span>
                                                    </label>
                                                </template>
                                            </div>
                                            <p x-show="!assignmentPics.length" class="mt-1.5 text-xs text-muted">Belum ada akun yang dapat menjadi PIC.</p>
                                            <p x-show="!assignForm.pic_ids.length && task.status !== 'backlog'" class="mt-1.5 text-xs text-red-600">Tugas pada status ini wajib memiliki PIC.</p>
                                        </div>
                                        <p class="text-xs text-muted">Mengatur PIC tidak mengubah status tugas. PIC yang ditambah dan dilepas tercatat di histori.</p>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" class="{{ $button }}" :disabled="assigning" @click="assigneeState = 'idle'">Batal</button>
                                            <button type="submit" class="{{ $primaryButton }}" :disabled="!canSaveAssignment" x-text="assigning ? 'Menyimpan…' : 'Simpan PIC'"></button>
                                        </div>
                                    </form>
                                </template>
                                <div x-show="assigneeState === 'error'" class="flex justify-end gap-3">
                                    <button type="button" class="text-xs font-semibold text-muted hover:text-ink" @click="assigneeState = 'idle'">Tutup</button>
                                    <button type="button" class="text-xs font-semibold text-primary hover:underline" @click="openAssign()">Coba lagi</button>
                                </div>
                                <button x-show="assigneeState === 'loading'" type="button" class="self-end text-xs font-semibold text-muted hover:text-ink" @click="assigneeState = 'idle'">Tutup</button>
                            </div>
                        </div>
                    </section>

                    @include('pages.tasks.components.task-evidence')

                    {{-- Diskusi (TASK-16): komentar dan balasan dua arah; tidak mengubah status, review, atau PIC. Isi selalu teks (x-text). --}}
                    <section data-task-comments aria-labelledby="task-comments-title">
                        <div class="flex items-center justify-between gap-2">
                            <h3 id="task-comments-title" class="{{ $sectionTitle }}">Diskusi</h3>
                            <span x-show="commentState === 'ready' && comments.length" class="text-xs text-muted" x-text="`${comments.length} komentar`"></span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted">Untuk koordinasi dan masukan. Mengirim komentar tidak mengubah status, PIC, atau keputusan review.</p>

                        <div class="mt-3" :aria-busy="commentState === 'loading'">
                            <div x-show="commentState === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Memuat diskusi">
                                <div class="h-14 rounded-lg bg-soft"></div>
                                <div class="h-14 rounded-lg bg-soft"></div>
                            </div>
                            <div x-show="commentState === 'error'" x-cloak class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-700" role="alert">
                                <span x-text="commentError"></span>
                                <button type="button" class="shrink-0 font-semibold underline" @click="loadComments()">Coba lagi</button>
                            </div>

                            <ol x-show="commentState === 'ready' && comments.length" class="flex flex-col gap-3">
                                <template x-for="thread in commentThreads" :key="thread.root.id">
                                    <li class="rounded-lg border border-line p-3">
                                        <template x-for="comment in [thread.root, ...thread.replies]" :key="comment.id">
                                            <article :data-comment="comment.id" :class="comment.id === thread.root.id ? '' : 'mt-3 ml-3 border-l-2 border-line pl-3 sm:ml-5'">
                                                <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                                                    <span class="font-semibold text-ink" x-text="comment.author?.fullname ?? 'Pengguna tidak dikenal'"></span>
                                                    <span x-show="comment.author?.role?.name" class="rounded bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-label" x-text="comment.author?.role?.name"></span>
                                                    <time class="text-muted" :datetime="comment.created_at" x-text="formatDateTime(comment.created_at)"></time>
                                                </p>
                                                <p x-show="comment.reply_to" class="mt-1 text-xs text-muted" x-text="`Membalas ${comment.reply_to?.author?.fullname ?? 'komentar'}`"></p>
                                                <p class="mt-1 text-sm break-words whitespace-pre-line text-ink" x-text="comment.content"></p>
                                                <button x-show="canComment" type="button" class="mt-1 rounded text-xs font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary"
                                                    :aria-label="`Balas komentar ${comment.author?.fullname ?? ''}`" @click="startReply(comment)">Balas</button>
                                            </article>
                                        </template>
                                    </li>
                                </template>
                            </ol>
                            <p x-show="commentState === 'ready' && !comments.length" class="rounded-lg border border-dashed border-line bg-soft px-3 py-4 text-center text-sm text-muted">Belum ada komentar.</p>
                        </div>

                        {{-- Kegagalan kirim tetap terlihat walaupun form tidak lagi tersedia (mis. tugas baru saja selesai). --}}
                        <p x-show="commentFormError" x-cloak x-text="commentFormError" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" role="alert"></p>

                        <form x-show="canComment" class="mt-3 flex flex-col gap-2" novalidate @submit.prevent="sendComment()">
                            <div x-show="replyTarget" class="flex items-start justify-between gap-2 rounded-lg bg-soft px-3 py-2 text-xs" data-reply-target>
                                <p class="min-w-0">
                                    <span class="font-semibold text-ink" x-text="`Membalas ${replyTarget?.author?.fullname ?? 'komentar'}`"></span>
                                    <span class="block truncate text-muted" x-text="replyTarget?.content"></span>
                                </p>
                                <button type="button" class="shrink-0 font-semibold text-muted hover:text-ink" @click="cancelReply()">Batal</button>
                            </div>
                            <label for="task-comment-input" class="sr-only">Tulis komentar</label>
                            <textarea id="task-comment-input" x-ref="commentInput" rows="3" maxlength="2000" x-model="commentForm.content" placeholder="Tulis komentar…"
                                class="{{ $textareaClass }}" :disabled="sendingComment" @input="commentFormError = ''"
                                @keydown.ctrl.enter.prevent="sendComment()" @keydown.meta.enter.prevent="sendComment()"></textarea>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs text-muted" x-text="`${commentForm.content.length}/2000 · Ctrl+Enter untuk mengirim`"></span>
                                <button type="submit" class="{{ $primaryButton }}" :disabled="sendingComment || !commentForm.content.trim()"
                                    x-text="sendingComment ? 'Mengirim…' : (replyTarget ? 'Kirim Balasan' : 'Kirim Komentar')"></button>
                            </div>
                        </form>
                        <p x-show="commentReadOnlyNote" class="mt-3 rounded-lg border border-line bg-soft px-3 py-2 text-xs text-muted" data-comment-read-only x-text="commentReadOnlyNote"></p>
                    </section>

                    {{-- Histori aktivitas (TASK-08) --}}
                    <section>
                        <h3 class="{{ $sectionTitle }}">Histori Aktivitas</h3>
                        <div class="mt-3" :aria-busy="activityState === 'loading'">
                            <div x-show="activityState === 'loading'" class="flex animate-pulse flex-col gap-3" aria-label="Memuat histori aktivitas">
                                <div class="h-10 rounded-lg bg-soft"></div>
                                <div class="h-10 rounded-lg bg-soft"></div>
                                <div class="h-10 rounded-lg bg-soft"></div>
                            </div>
                            <div x-show="activityState === 'error'" x-cloak class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-700" role="alert">
                                <span x-text="activityError"></span>
                                <button type="button" class="shrink-0 font-semibold underline" @click="loadActivities()">Coba lagi</button>
                            </div>
                            <ol x-show="activityState === 'ready' && activities.length" class="relative flex flex-col gap-4 border-l border-line pl-5">
                                <template x-for="activity in activities" :key="activity.id">
                                    <li class="relative">
                                        <span class="absolute top-1 -left-[25px] size-2.5 rounded-full border-2 border-surface bg-primary"></span>
                                        <p class="text-sm font-semibold text-ink" x-text="activity.action_label"></p>
                                        <p x-show="activityDetail(activity)" class="mt-0.5 text-xs text-muted" x-text="activityDetail(activity)"></p>
                                        <p class="mt-0.5 text-xs text-muted"><span x-text="activity.actor?.fullname ?? 'Sistem'"></span> · <span x-text="formatDateTime(activity.created_at)"></span></p>
                                    </li>
                                </template>
                            </ol>
                            <p x-show="activityState === 'ready' && !activities.length" class="rounded-lg border border-dashed border-line bg-soft px-3 py-4 text-center text-sm text-muted">Belum ada aktivitas yang tercatat.</p>
                        </div>
                    </section>
                </div>
            </template>
        </div>
    </aside>
</div>
