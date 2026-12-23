{{-- Tab Master Kategori (Admin, Manajer, Supervisor). --}}
<div x-data="taskCategories" x-show="section === 'categories'" x-cloak data-task-categories>
    <section class="{{ $card }} p-3 sm:p-4" aria-labelledby="category-master-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="category-master-title" class="text-base font-semibold text-ink">Master Kategori Pekerjaan</h2>
                <p class="text-xs text-muted">Berlaku untuk seluruh divisi. Kategori nonaktif tetap tampil pada tugas lama.</p>
            </div>
            <button type="button" class="{{ $primaryButton }}" @click="openForm()"><x-icon name="plus" class="size-4" /> Tambah Kategori</button>
        </div>

        <p x-show="state === 'loading'" class="mt-4 text-sm text-muted" role="status">Memuat kategori…</p>
        <div x-show="state === 'error'" class="mt-4 flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
            <span x-text="message"></span>
            <button type="button" class="font-semibold underline" @click="load()">Coba lagi</button>
        </div>
        <p x-show="state === 'ready' && !categories.length" class="mt-4 text-sm text-muted">Belum ada kategori pekerjaan.</p>

        <ul x-show="state === 'ready'" class="mt-4 divide-y divide-line rounded-lg border border-line">
            <template x-for="category in categories" :key="category.id">
                <li class="flex flex-wrap items-start justify-between gap-3 p-3">
                    <div class="min-w-0 flex-1 basis-60">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-ink">
                            <span class="break-words" x-text="category.name"></span>
                            <span class="{{ $badge }}" :class="category.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700'" x-text="category.is_active ? 'Aktif' : 'Nonaktif'"></span>
                        </p>
                        <p class="mt-0.5 text-xs break-words text-muted" x-text="category.description || 'Belum ada deskripsi.'"></p>
                        <p class="mt-1 text-xs text-muted">
                            Dibuat <span x-text="category.created_at?.slice(0, 10) ?? '-'"></span> · Diperbarui <span x-text="category.updated_at?.slice(0, 10) ?? '-'"></span>
                        </p>
                        <p x-show="!category.can_edit" class="mt-1 text-xs text-muted">Hanya Admin yang dapat mengelola kategori ini.</p>
                        <p x-show="category.can_edit && !category.can_delete" class="mt-1 text-xs text-muted">Sudah digunakan tugas: hanya Admin yang dapat menghapus. Anda dapat menonaktifkannya.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button x-show="category.can_edit" type="button" class="{{ $button }}" @click="openForm(category)" :aria-label="`Ubah kategori ${category.name}`">Ubah</button>
                        <button x-show="category.can_activate || category.can_deactivate" type="button" class="{{ $button }}" :disabled="busy" @click="toggle(category)" x-text="category.is_active ? 'Nonaktifkan' : 'Aktifkan'"></button>
                        <button x-show="category.can_delete" type="button" class="{{ $button }} border-red-200! text-red-700!" @click="deleting = category" :aria-label="`Hapus kategori ${category.name}`">Hapus</button>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    <div x-show="editing" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="category-form-title" @keydown.escape.window="!busy && (editing = null)">
        <div class="absolute inset-0 bg-slate-900/50" @click="!busy && (editing = null)"></div>
        <form class="relative flex w-full max-w-md flex-col gap-4 rounded-panel border border-line bg-surface p-5 shadow-lg" novalidate @submit.prevent="save()">
            <h2 id="category-form-title" class="text-base font-semibold text-ink" x-text="editing?.id ? 'Ubah Kategori' : 'Tambah Kategori'"></h2>
            <p x-show="editing?.code === 'lainnya'" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori bawaan Lainnya meminta keterangan jenis pekerjaan pada setiap tugas. Perubahan di sini memengaruhi tugas yang memakainya.</p>
            <div>
                <label for="category-name" class="mb-1.5 block text-xs font-semibold text-label">Nama Kategori <span class="text-red-500">*</span></label>
                <input id="category-name" type="text" x-model="form.name" maxlength="100" class="h-9 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink" :class="errors.name && 'border-red-500!'">
                <p x-show="errors.name" x-text="errors.name" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <div>
                <label for="category-description" class="mb-1.5 block text-xs font-semibold text-label">Deskripsi <span class="text-red-500">*</span></label>
                <textarea id="category-description" x-model="form.description" rows="3" maxlength="1000" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink" :class="errors.description && 'border-red-500!'"></textarea>
                <p x-show="errors.description" x-text="errors.description" class="mt-1.5 text-xs text-red-600"></p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="{{ $button }}" :disabled="busy" @click="editing = null">Batal</button>
                <button type="submit" class="{{ $primaryButton }}" :disabled="busy" x-text="busy ? 'Menyimpan…' : 'Simpan'"></button>
            </div>
        </form>
    </div>

    <div x-show="deleting" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-label="Konfirmasi hapus kategori" @keydown.escape.window="!busy && (deleting = null)">
        <div class="absolute inset-0 bg-slate-900/50" @click="!busy && (deleting = null)"></div>
        <div class="relative w-full max-w-md rounded-panel border border-line bg-surface p-5 shadow-lg">
            <p class="text-sm font-semibold text-ink">Hapus kategori <span x-text="deleting?.name"></span>?</p>
            <p x-show="deleting?.is_used" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Kategori ini sudah digunakan tugas. Tugas dan historinya tetap menampilkan kategori ini.</p>
            <p x-show="deleting?.code === 'lainnya'" class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">Ini kategori bawaan Lainnya. Setelah dihapus, tugas baru tidak lagi dapat memakai keterangan bebas.</p>
            <p class="mt-2 text-xs text-muted">Kategori yang dihapus tidak dapat dipilih lagi.</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="{{ $button }}" :disabled="busy" @click="deleting = null">Batal</button>
                <button type="button" class="{{ $button }} border-red-200! text-red-700!" :disabled="busy" @click="remove()">Hapus</button>
            </div>
        </div>
    </div>
</div>
