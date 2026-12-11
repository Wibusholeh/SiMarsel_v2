# Kontrak API Create Konten: Workflow, PIC Produksi, Talent, Link Hasil, Deadline & Status

Kontrak backend untuk pengelolaan kandidat PIC Produksi, assignment PIC Produksi, informasi Talent, Link Hasil (`SAV-12` / `SAV-39`), pengisian/perubahan deadline dan History (`SAV-13` / `SAV-43`), serta master status baru dan pembaruan Status Produksi / Status Talent (`SAV-12` / `SAV-55`) pada modul Create Konten.

Seluruh endpoint berada di bawah middleware `auth` existing SiMarsel (**wajib login**, tanpa penambahan role atau permission baru). Aturan sesi dan CSRF mengikuti [authentication.md](authentication.md).

## 1. Hasil Audit Layer Aplikasi Existing (Technical Note 1)

Audit sebelum implementasi pada `routes/api.php`, `app/Http/Controllers/CreativeDesk/`, `app/Http/Requests/CreativeDesk/`, `app/Http/Resources/`, `app/Services/`, `app/Repositories/`, dan `bootstrap/app.php`:

- **Model & schema:** `App\Models\Content`, `App\Models\ContentEvent` (tabel `events`), `App\Models\Option`, `App\Models\Account`, dan `App\Models\Division` sudah tersedia dari `SAV-35`, `SAV-36`, dan `SAV-42`. Kolom PIC Produksi kanonis di schema adalah `contents.pic_account_id` (`bigint unsigned null`, FK ke `accounts.id` `ON DELETE RESTRICT`), sesuai penyelarasan `SAV-55` (menggantikan `editor_account_id`).
- **Route & controller CreativeDesk existing:** `routes/api.php` baru memiliki grup `creative-desk/dashboard` (`GET /filters`, `GET /deadlines`) milik modul Dashboard (`SAV-3`/`SAV-6`). Belum ada endpoint tulis untuk assignment PIC Produksi, Talent, atau Link Hasil.
- **Pola kelayakan divisi existing:** `App\Services\CreativeDeskDashboardDataValidator` mengenali divisi Marketing (`code_division = 'MKT'`, case-insensitive dan trim) dan Creative (`code_division = 'CRT'`, case-insensitive dan trim) tanpa fallback nama tampilan. `App\Repositories\CreativeDeskDashboardRepository::picOptions()` dipakai khusus filter Dashboard (menyertakan akun nonaktif berhistori). Modul Dashboard juga selaras memakai istilah PIC Produksi (`pic_ids[]`, `pics`).
- **Autentikasi & error JSON:** `routes/api.php` melindungi seluruh grup dengan `middleware('auth')`; `bootstrap/app.php` memasang cookie/session/CSRF pada grup `api` serta merender `401`, `403`, `404`, dan `422` sebagai JSON.
- **Audit deadline & FK `events.content_id` (`SAV-13` / `SAV-43`):** sebelum implementasi `SAV-43`, tidak ada kode di `app/` maupun `routes/` yang menulis `contents.upload_date` (kolom hanya dibaca read-only oleh modul Dashboard). Pada `database/migrations/2026_11_25_100002_create_events_table.php` baris 13, foreign key `events.content_id` sudah menggunakan `->constrained('contents')->restrictOnDelete()` (`ON DELETE RESTRICT`, bukan `CASCADE`), dan `events.reason` (`2026_11_25_110000_add_reason_to_events_table.php`) sudah nullable dengan index `(content_id, field)` serta `(content_id, at)`. Tidak ada perubahan FK atau tabel History baru.

## 2. Keputusan Desain

1. **Riwayat assignment memakai tabel `events` (`App\Models\ContentEvent`):**
   - Setiap perubahan `contents.pic_account_id` dicatat dalam satu transaksi database (`DB::transaction`) ke tabel `events` dengan `field = 'pic_account_id'`, `from_value` (ID lama; `null` hanya pada event sebelum kolom PIC wajib), `to_value` (ID baru), `user_id` (akun login), `reason = null`, dan `at = now()`. Baris `contents` dibaca ulang dengan row lock (`lockForUpdate()`) di dalam transaksi agar nilai lama (`from_value`) dan pengecekan no-op selalu konsisten dengan database saat ada perubahan bersamaan. Jika nilai tidak berubah, event baru tidak dibuat.
   - Setiap perubahan `contents.link` juga membaca ulang baris `contents` dengan `lockForUpdate()` dan mencatat ke tabel `events` (`field = 'link'`) dalam transaksi yang sama dengan pembaruan `contents.link` dan `contents.link_at`.
   - **Catatan gap untuk tinjauan `SAV-48`:** `events` menyimpan ID akun sebagai teks (`from_value`/`to_value`), bukan snapshot nama/divisi historis. Karena penghapusan fisik akun berhistori dicegah (`ON DELETE RESTRICT`), nama/divisi tetap dapat dibaca dari `accounts` dan `divisions`; namun jika akun berpindah divisi di masa depan, tabel `events` tidak menyimpan snapshot divisi saat assignment terjadi.
2. **Konten arsip (`archived = true`) bersifat read-only:** `GET /api/creative-desk/contents/{content}/workflow` tetap dapat dibuka (`200 OK`), sedangkan endpoint mutasi (`PATCH /pic`, `PATCH /talent`, `PATCH /result-link`, `PATCH /deadline`, `PATCH /production-status`, `PATCH /talent-status`) memverifikasi status `archived` di dalam `DB::transaction()` setelah `lockForUpdate()` dan menolak perubahan dengan HTTP `422` (`"Konten sudah diarsipkan dan tidak dapat diubah."`) tanpa mengubah data maupun menambah event.
3. **Divisi PIC & PIC Produksi wajib (`pic_division_id` & `pic_account_id`):** kolom `contents.pic_division_id` dan `contents.pic_account_id` bersifat `NOT NULL` (migrasi `2026_12_10_120000_make_pic_columns_required_on_contents_table.php`, arahan atasan). `PATCH /pic` mewajibkan kedua key terisi (`required`); PIC tidak dapat dilepas (`null` ditolak `422`), hanya diganti. `pic_division_id` harus merujuk divisi Marketing atau Creative (`422` jika divisi lain) dan `accounts.division_id` akun harus sama dengan `pic_division_id`. Perubahan `pic_division_id` tidak menulis baris `events`; event `field = 'pic_account_id'` hanya dicatat jika `pic_account_id` berubah.
4. **PIC Produksi historis nonaktif:** `GET /api/creative-desk/pic-candidates` hanya mengembalikan akun aktif divisi Marketing/Creative (dan opsional filter `?division_id=X` untuk menyaring satu divisi Creative/Marketing), sedangkan `GET /api/creative-desk/contents/{content}/workflow` tetap menampilkan nama, `is_active: false`, dan divisi PIC Produksi historis serta `pic_division` yang tercatat pada konten.
5. **Talent bukan akun:** `contents.talent_name` hanya menerima ID opsi aktif dari `options` dengan `key = 'talentName'` atau `null`.
6. **Master Status Produksi & Status Talent (`SAV-12` / `SAV-55`):**
   - Master `options.key = 'creative'` (Status Produksi, 7 opsi): `creative:1` Script, `creative:2` Execution, `creative:3` Editing, `creative:4` QC, `creative:5` Revision, `creative:6` Ready, `creative:7` Posted.
   - Master `options.key = 'talent'` (Status Talent, 5 opsi): `talent:1` Menunggu, `talent:2` Dijadwalkan, `talent:3` Berjalan, `talent:4` Selesai, `talent:5` Tidak Diperlukan.
   - `PATCH /production-status` menentukan kewenangan perubahan berdasarkan role dan divisi (`code_division` `'MKT'`/`'CRT'` via `CreativeDeskDashboardFilter`, tanpa fallback nama tampilan) melalui `App\Policies\ContentPolicy::changeProductionStatus()` (dipanggil di dalam `DB::transaction()` setelah `lockForUpdate()` dan `assertNotArchived`), mencatat riwayat di `events` (`field = 'production_status'`, `reason = null`, no-op jika nilai sama), serta mengelola `contents.production_done_at` sebagai penanda waktu produksi selesai (bukan acuan KPI: diisi `now()` saat masuk `Ready` (`creative:6`) atau `Posted` (`creative:7`) hanya jika sebelumnya `null` dan direset ke `null` saat kembali ke `Script..Revision`).
   - Kredit KPI individu dan divisi dibaca langsung dari `contents.pic_account_id` dan `contents.pic_division_id` milik konten yang statusnya saat ini `Posted` (`options.semantic = 'Posted'`). Selama berstatus `Posted`, `pic_account_id` dan `pic_division_id` dikunci lewat `ContentWorkflowService::assertPicChangeAllowed()` (mengembalikan `422` bila diubah via `PATCH /pic` maupun jalur Edit Konten seperti `#203`; pengiriman ulang nilai yang sama tetap diizinkan sebagai no-op `200`). Kembali ke `Revision` mencabut kredit dan membuka kembali kunci perubahan PIC. Evaluasi tahap menggunakan `options.semantic`, bukan `label`.
   - Saat mengubah status ke `Posted` (`creative:7`), `published_date` wajib dikirim (`YYYY-MM-DD`, boleh tanggal lampau atau hari ini `Asia/Jakarta`, menolak tanggal masa depan dan non-`Posted` yang menyertakan `published_date`). Backend menyimpan `published_date` + `published_by` serta mencatat koreksi ke `events` (`field = 'published_date'`) dalam satu transaksi yang sama, dan mempertahankan `published_date` + `published_by` saat status mundur dari `Posted`.
   - `PATCH /talent-status` berlaku untuk semua tipe konten (`Video`, `Carousel`, `Singlepost`; nilai awal `null`), menerima opsi aktif `key = 'talent'` atau JSON eksplisit `{"talent_status": null}` (field hilang/kosong/spasi ditolak `422`), dan tidak menyentuh `contents.talent_name`.
   - Production Queue Dashboard (`SAV-26`) mengelompokkan `Script -> script`, `Execution` + `Editing -> editing`, `QC -> qc`, `Revision -> revision`, `Ready -> upload`, serta mengecualikan `Posted` dari antrean produksi.
7. **Deadline & History (`SAV-13` / `SAV-43`):**
   - Sumber deadline adalah `contents.upload_date` (`YYYY-MM-DD`). Nilai lama selalu dibaca dari baris terkunci (`lockForUpdate()`) di dalam `DB::transaction()`.
   - Pengisian pertama (`upload_date` sebelumnya `NULL`): menyimpan tanggal baru dan mencatat event `field = 'upload_date'`, `from_value = null`, `to_value = "<tanggal baru>"`, `reason = null`, `user_id = akun login`, `at = now()`. Jika klien mengirim `reason` pada pengisian pertama, nilai tersebut diabaikan (tetap disimpan `NULL`).
   - Perubahan deadline (`upload_date` sebelumnya terisi dan berbeda): wajib menyertakan `reason` non-kosong (kosong/spasi/tab ditolak `422`), disimpan setelah `trim()`.
   - Tanggal sama dengan deadline saat ini: no-op (`200 OK`), tidak membuat event baru.
   - Menghapus deadline (`upload_date: null`) ditolak `422`; konten `archived = true` ditolak `422` (`"Konten sudah diarsipkan dan tidak dapat diubah."`).
   - Jika insert `events` gagal, transaksi di-rollback sehingga `contents.upload_date` tidak berubah.
   - Riwayat deadline dimuat terpisah (`ContentEvent::where('field', 'upload_date')`) ke relasi `deadlineEvents` agar `assignment_history` (`field = 'pic_account_id'`) tetap terisolasi.
8. **Tanggal rencana mulai produksi & penanda keterlambatan skrip H-3 (`SAV-55 review`):**
   - Kolom `contents.production_start_date` (`date`, opsional/nullable, baris lama tetap `NULL`) menyimpan tanggal rencana mulai produksi yang terpisah dari deadline Posted (`contents.upload_date`).
   - Pada `ContentWorkflowResource`, backend mengembalikan `production_start_date` (`Y-m-d` atau `null`), `script_due_date` (`production_start_date - 3` hari kalender, atau `null` jika `production_start_date` kosong), dan `script_late` (`bool` atau `null`):
     - `null` jika `production_start_date` bernilai `null`.
     - `false` jika konten berprioritas `Trend` (`priority:2`) atau `Urgent` (`priority:3`), sesuai aturan D3.
     - `true` jika `script_ready_at` terisi dengan tanggal `Asia/Jakarta` (WIB) `> script_due_date`, atau jika `script_ready_at` kosong dan tanggal hari ini WIB `> script_due_date`.
     - selain kondisi di atas bernilai `false`.
     - Penanda ini hanya bersifat informatif dan tidak menolak penyimpanan.
   - Helper `ContentWorkflowService::syncScriptReadyAt(Content $locked, string $newScriptStatus)` menyinkronkan `contents.script_ready_at` berdasarkan `options(key = 'script', semantic = 'Ready')` (bukan label): mengisi `now()` saat masuk `Ready` dan `script_ready_at` masih `null`, mempertahankan nilai saat tetap `Ready`, serta mengosongkan menjadi `null` saat keluar dari `Ready`, tanpa membuka transaksi atau memanggil `save()`.
   - `contents.script_ready_at` diisi saat Status Produksi pertama kali keluar dari tahap `Script` (semantic `Script`), dipertahankan selama konten berada di tahap berikutnya, dan dikosongkan bila kembali ke `Script`. Kolom `script_status` dan `qc_status` (serta `qc_at`) sudah dihapus; tahap skrip dan QC kini hanya dilacak lewat Status Produksi.

## 3. Daftar Endpoint

| Method | Endpoint | Route Name | Fungsi |
|---|---|---|---|
| `GET` | `/api/creative-desk/pic-candidates` | `api.creative-desk.pic-candidates` | Daftar kandidat PIC Produksi aktif divisi Marketing atau Creative |
| `GET` | `/api/creative-desk/contents/{content}/workflow` | `api.creative-desk.contents.workflow.show` | Detail PIC Produksi (termasuk historis nonaktif), Talent, Link Hasil, Status Produksi, dan riwayat assignment |
| `PATCH` | `/api/creative-desk/contents/{content}/pic` | `api.creative-desk.contents.pic.update` | Assign atau ganti PIC Produksi konten + catat riwayat di `events` |
| `PATCH` | `/api/creative-desk/contents/{content}/talent` | `api.creative-desk.contents.talent.update` | Isi, ubah, atau kosongkan Talent (`options.key = 'talentName'`) |
| `PATCH` | `/api/creative-desk/contents/{content}/result-link` | `api.creative-desk.contents.result-link.update` | Isi atau ubah satu Link Hasil (`contents.link`, `contents.link_at`) tanpa mengubah field lain |
| `PATCH` | `/api/creative-desk/contents/{content}/deadline` | `api.creative-desk.contents.deadline.update` | Isi atau ubah deadline (`contents.upload_date`) + wajib alasan saat ubah + catat event `upload_date` |
| `PATCH` | `/api/creative-desk/contents/{content}/production-status` | `api.creative-desk.contents.production-status.update` | Ubah Status Produksi (`options.key = 'creative'`) + kelola `production_done_at` + catat event `production_status` |
| `PATCH` | `/api/creative-desk/contents/{content}/talent-status` | `api.creative-desk.contents.talent-status.update` | Ubah atau kosongkan Status Talent (`options.key = 'talent'`, semua tipe konten) |

## 4. Kontrak Request & Response

### 4.1 `GET /api/creative-desk/pic-candidates`

Mengembalikan akun SiMarsel dengan `is_active = true` dan `division` termasuk Marketing (`MKT`/`Marketing`) atau Creative (`CRT`/`Creative`), urut `fullname ASC, id ASC`. Mendukung query parameter opsional `?division_id=<id>` (harus integer `>= 1` dan merujuk divisi Marketing atau Creative; ditolak `422` jika bukan) untuk menyaring kandidat dari divisi tersebut saja. Jika belum ada kandidat yang memenuhi syarat, mengembalikan `200 OK` dengan `"data": []`.

```json
{
    "data": [
        {
            "id": 2,
            "fullname": "Dimas Creative",
            "username": "dimas.crt",
            "is_active": true,
            "division_id": 2,
            "division": {
                "id": 2,
                "code_division": "CRT",
                "name": "Creative"
            }
        }
    ]
}
```

### 4.2 `GET /api/creative-desk/contents/{content}/workflow`

Mengembalikan status workflow konten saat ini, termasuk PIC Produksi historis yang sudah nonaktif (`is_active: false`) dan riwayat assignment (`events.field = 'pic_account_id'`, terbaru terlebih dahulu).

```json
{
    "data": {
        "id": 1,
        "title": "Video Promosi ASN",
        "archived": false,
        "pic_division_id": 2,
        "pic_division": {
            "id": 2,
            "code_division": "CRT",
            "name": "Creative"
        },
        "pic_account_id": 2,
        "pic_label": "Dimas Creative",
        "pic": {
            "id": 2,
            "fullname": "Dimas Creative",
            "username": "dimas.crt",
            "is_active": true,
            "division_id": 2,
            "division": {
                "id": 2,
                "code_division": "CRT",
                "name": "Creative"
            }
        },
        "talent_name": "talentName:1",
        "talent": {
            "id": "talentName:1",
            "label": "Talent 1"
        },
        "talent_status": "talent:2",
        "talent_status_option": {
            "id": "talent:2",
            "label": "Dijadwalkan",
            "semantic": "Dijadwalkan"
        },
        "link": "https://drive.google.com/file/d/result-v1/view",
        "link_at": "2026-12-02T09:15:00+07:00",
        "upload_date": "2026-12-15",
        "production_start_date": "2026-12-10",
        "script_due_date": "2026-12-07",
        "script_late": false,
        "production_status": "creative:1",
        "production_done_at": null,
        "published_date": null,
        "published_by": null,
        "status_label": "Status Produksi",
        "production_status_option": {
            "id": "creative:1",
            "label": "Script",
            "semantic": "Script"
        },
        "assignment_history": [
            {
                "id": 1,
                "field": "pic_account_id",
                "from_value": null,
                "to_value": "2",
                "user_id": 1,
                "actor_fullname": "Rina Coordinator",
                "at": "2026-12-02T09:14:00+07:00"
            }
        ],
        "deadline_history": [
            {
                "id": 3,
                "field": "upload_date",
                "from_value": "2026-12-10",
                "to_value": "2026-12-15",
                "reason": "Menunggu revisi audio",
                "is_initial": false,
                "user_id": 1,
                "actor_fullname": "Rina Coordinator",
                "at": "2026-12-03T09:20:00+07:00"
            },
            {
                "id": 2,
                "field": "upload_date",
                "from_value": null,
                "to_value": "2026-12-10",
                "reason": null,
                "is_initial": true,
                "user_id": 4,
                "actor_fullname": "Budi Former",
                "at": "2026-12-01T08:00:00+07:00"
            }
        ],
        "production_status_history": [
            {
                "id": 4,
                "field": "production_status",
                "from_value": "creative:1",
                "to_value": "creative:2",
                "user_id": 2,
                "actor_fullname": "Dimas Creative",
                "at": "2026-12-03T10:00:00+07:00"
            }
        ],
        "published_date_history": []
    }
}
```

### 4.3 `PATCH /api/creative-desk/contents/{content}/pic`

- Request body: `{"pic_division_id": 2, "pic_account_id": 2}`. Keduanya wajib terisi; unassign tidak tersedia karena kolom PIC `NOT NULL`.
- Validasi (`UpdateContentPicRequest`):
  - Kedua field `pic_division_id` dan `pic_account_id` wajib diisi (`required`, `integer`, `min:1`). Key hilang, `null`, `""`, atau whitespace ditolak `422` (`"Divisi PIC wajib dipilih."` / `"PIC Produksi wajib dipilih."`).
  - `pic_division_id`: wajib ada di `divisions` dan termasuk divisi Creative/Marketing (`CreativeDeskDashboardFilter::isCreativeDivision()` / `isMarketingDivision()`). Divisi lain ditolak `422` (`"Divisi PIC harus berasal dari divisi Marketing atau Creative."`).
  - `pic_account_id`: akun wajib aktif dan eligible, dan `accounts.division_id` akun harus sama dengan `pic_division_id` (`"PIC Produksi harus berasal dari divisi yang dipilih."`).
  - Ditolak `422` jika konten berstatus `Posted` (`options.semantic = 'Posted'`) dan request mengubah `pic_account_id` atau `pic_division_id` (diperiksa lewat `ContentWorkflowService::assertPicChangeAllowed()`, dipakai bersama oleh `PATCH /pic` dan modul Edit Konten `#203`: `"PIC Produksi dan divisi PIC tidak dapat diubah saat konten berstatus Posted. Ubah status ke Revision terlebih dahulu."`). Mengirim ulang nilai `pic_division_id` dan `pic_account_id` yang persis sama saat `Posted` tetap diterima (`200 OK`, no-op tanpa event baru).
  - Ditolak `422` jika konten `archived = true` (`"Konten sudah diarsipkan dan tidak dapat diubah."`).
- Efek transaksi (`DB::transaction()` + `lockForUpdate()`): memperbarui `contents.pic_division_id` dan `contents.pic_account_id`. Event `field = 'pic_account_id'` hanya dicatat bila `pic_account_id` berubah (perubahan `pic_division_id` saja tidak mencatat event).
- Response `200 OK`: format sama dengan `ContentWorkflowResource` (termasuk `pic_division_id`, `pic_division`, `pic_account_id`, dan `pic_label`).

### 4.4 `PATCH /api/creative-desk/contents/{content}/talent`

- Request body: `{"talent_name": "talentName:1"}` atau `{"talent_name": null}`
- Validasi (`UpdateContentTalentRequest`): `present`, `nullable`, `string`, `max:64`; jika non-null wajib ada di `options` dengan `key = 'talentName'` dan `archived = false`.
- Response `200 OK`: format sama dengan `ContentWorkflowResource`.

### 4.5 `PATCH /api/creative-desk/contents/{content}/result-link`

- Request body: `{"link": "https://drive.google.com/file/d/result-v1/view"}`
- Validasi (`UpdateContentResultLinkRequest`): spasi tepi di-trim, `required`, `string`, `url:http,https`, `max:2048`.
- Efek: hanya mengubah `contents.link` dan `contents.link_at` serta mencatat event `field = 'link'`. Tidak mengubah field konten lain maupun `production_status`.
- Response `200 OK`: format sama dengan `ContentWorkflowResource`.

### 4.6 `PATCH /api/creative-desk/contents/{content}/deadline`

- Request body:
  - Pengisian pertama (`upload_date` sebelumnya `null`): `{"upload_date": "2026-12-10"}` (field `reason` bersifat opsional dan diabaikan menjadi `null` jika ikut dikirim).
  - Perubahan deadline (`upload_date` sebelumnya terisi): `{"upload_date": "2026-12-15", "reason": "Menunggu revisi audio"}`.
- Validasi (`UpdateContentDeadlineRequest` + `ContentWorkflowService`):
  - `upload_date`: `required`, `string`, `date_format:Y-m-d` (`null`, kosong, atau format lain ditolak `422`).
  - `reason`: `nullable`, `string`, `max:1000`; wajib non-kosong setelah `trim()` jika `upload_date` di database sebelumnya sudah terisi dan nilainya berubah.
  - Ditolak `422` jika konten berstatus `archived = true`.
- Efek: hanya mengubah `contents.upload_date` dan mencatat 1 baris di `events` (`field = 'upload_date'`) dalam satu `DB::transaction()` (rollback jika insert event gagal). Tidak mengubah `published_date`, `created_date`, `production_status`, `pic_account_id`, maupun event lama.
- Response `200 OK`: format sama dengan `ContentWorkflowResource` (termasuk `upload_date` dan `deadline_history`).

### 4.7 `PATCH /api/creative-desk/contents/{content}/production-status`

- Request body:
  - Target non-`Posted`: `{"production_status": "creative:6"}` (`published_date` dilarang disertakan).
  - Target `Posted` (`creative:7`): `{"production_status": "creative:7", "published_date": "2026-12-07"}` (`published_date` wajib, format `YYYY-MM-DD`, `<= hari ini` timezone `Asia/Jakarta`).
- Validasi (`UpdateContentProductionStatusRequest`): `production_status` wajib ada di `options` (`key = 'creative'`, `archived = false`). Jika target adalah `Posted` (`creative:7`), `published_date` wajib valid `YYYY-MM-DD` dan tidak boleh melebihi tanggal hari ini WIB (masa depan ditolak `422`); backend tidak mengisi default tanggal otomatis. Jika target bukan `Posted`, menyertakan `published_date` (meski `null` atau sama) ditolak `422`. Konten `archived = true` ditolak `422`.
- Kewenangan per Peran/Divisi (`App\Policies\ContentPolicy::changeProductionStatus()`, dievaluasi dari `options.semantic` pada baris terkunci dan target, berlaku juga untuk koreksi `published_date` saat status sudah `Posted`):

| Peran / Divisi Aktor | Status Saat Ini | Target Status yang Diizinkan | Respons Jika Melanggar (`403 Forbidden`) |
|---|---|---|---|
| `Admin` (`ADM`) atau `Manager` (`MGR`), divisi apa pun atau tanpa divisi | Semua | Semua (`Script..Posted`, termasuk koreksi `published_date`) | - |
| Divisi Marketing (`code_division = 'MKT'`, semua role) | Semua | Semua (`Script..Posted`, termasuk koreksi `published_date`) | - |
| Divisi Creative (`code_division = 'CRT'`, termasuk `Supervisor` / `SPV`) | `Script`, `Execution`, `Editing`, `QC`, `Revision` | Hanya `Script`, `Execution`, `Editing`, `QC` | `"Anda tidak berwenang mengubah Status Produksi ke <Semantic>."` saat target `Revision`, `Ready`, atau `Posted` |
| Divisi Creative (`code_division = 'CRT'`, termasuk `Supervisor` / `SPV`) | `Ready` atau `Posted` | Tidak diizinkan mengubah | `"Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing."` |
| Divisi lain atau tanpa divisi (bukan `Admin`/`Manager`) | Semua | Tidak diizinkan mengubah | `"Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi."` |

- Urutan eksekusi: validasi request (`422`) -> `lockForUpdate()` -> `assertNotArchived()` (`422`) -> cek kewenangan (`403`) -> simpan dan catat `events`. Permintaan yang ditolak `403` atau `422` tidak mengubah data maupun menambah event.
- Efek (dalam satu `DB::transaction()` + `lockForUpdate()`):
  - Mengubah `contents.production_status` dan memperbarui `contents.production_done_at` (set jika `null` pada `Ready`/`Posted`, pertahankan tanggal pertama pada `Ready -> Posted`, reset ke `null` pada `Script..Revision`), serta mencatat `events` (`field = 'production_status'`, `reason = null`) hanya jika status berubah.
  - Selama berstatus `Posted`, `contents.pic_account_id` dan `contents.pic_division_id` dikunci agar kredit KPI pada konten konsisten; mundur ke `Revision` mencabut kredit dan membuka kunci perubahan PIC, sedangkan kembali `Posted` mengkreditkan `pic_account_id` dan `pic_division_id` terbaru. Koreksi `published_date` saat sudah `Posted` tidak mengubah PIC maupun kredit.
  - Untuk target `Posted`: jika `published_date` berbeda dengan nilai tersimpan (termasuk dari `null`), memperbarui `contents.published_date` dan `contents.published_by` ke akun login serta mencatat `events` (`field = 'published_date'`, `from_value = tanggal lama/null`, `to_value = tanggal baru`, `user_id = akun login`). Jika status sudah `Posted` dan hanya `published_date` dikoreksi, hanya event `published_date` yang dicatat (tanpa event `production_status`). Jika status dan tanggal sama, menjadi no-op.
  - Saat status mundur dari `Posted` ke tahap sebelumnya, `contents.published_date` dan `contents.published_by` tetap dipertahankan.
- Response `200 OK`: format sama dengan `ContentWorkflowResource` (termasuk `production_done_at`, `published_date`, `published_by`, `production_status_history`, dan `published_date_history`).

### 4.8 `PATCH /api/creative-desk/contents/{content}/talent-status`

- Request body: `{"talent_status": "talent:2"}` atau `{"talent_status": null}`
- Validasi (`UpdateContentTalentStatusRequest` + `ContentWorkflowService`): `present`, `nullable`, `string`, `max:64`; pengosongan hanya diterima via JSON eksplisit `{"talent_status": null}` (field tidak ada, `""`, atau `"   "` ditolak `422`). Jika non-null wajib opsi aktif `key = 'talent'`. Ditolak `422` jika `archived = true`.
- Efek: hanya mengubah `contents.talent_status`, tidak menyentuh `contents.talent_name` maupun `production_status`.
- Response `200 OK`: format sama dengan `ContentWorkflowResource` (termasuk `talent_status` dan `talent_status_option`).

## 5. Error Response

- `401 Unauthorized`: guest mengakses endpoint tanpa sesi login (`{"message": "Silakan login terlebih dahulu."}`).
- `403 Forbidden`: pada `PATCH /production-status`, aktor tidak berwenang mengubah Status Produksi:
  - Divisi lain atau tanpa divisi (bukan `Admin`/`Manager`): `"Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi."`
  - Divisi Creative (`CRT` / `'Creative'`) mengubah konten yang sedang `Ready` atau `Posted`: `"Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing."`
  - Divisi Creative (`CRT` / `'Creative'`) menetapkan target di luar `Script`, `Execution`, `Editing`, `QC` (misalnya `Revision`, `Ready`, atau `Posted`): `"Anda tidak berwenang mengubah Status Produksi ke <Semantic>."`
- `404 Not Found`: `{content}` tidak ditemukan (`{"message": "Data tidak ditemukan."}`).
- `419 Page Expired`: request `PATCH` tanpa header/token CSRF yang valid.
- `422 Unprocessable Entity`: konten berstatus `archived = true` (`"Konten sudah diarsipkan dan tidak dapat diubah."`); field `pic_division_id`, `pic_account_id`, atau `talent_status` tidak disertakan, bernilai kosong/spasi/tab, atau request non-JSON berujung `null`; `pic_division_id` / `?division_id` tidak ditemukan atau bukan divisi Marketing/Creative; `pic_division_id` atau `pic_account_id` bernilai `null`, atau akun tidak berasal dari `pic_division_id`; akun PIC Produksi tidak ditemukan/nonaktif/bukan divisi Marketing atau Creative; `talent_name` bukan opsi aktif `key = 'talentName'`; `production_status` bukan opsi aktif `key = 'creative'`; saat target `Posted`, `published_date` kosong/format bukan `YYYY-MM-DD`/melebihi hari ini WIB; pada target non-`Posted`, `published_date` ikut dikirim; `talent_status` bukan opsi aktif `key = 'talent'` atau dikirim pada konten non-`Video`; `link` bukan URL `http`/`https` yang valid; `upload_date` tidak diisi/`null`/bukan format `YYYY-MM-DD`; atau `reason` kosong/hanya spasi saat mengubah deadline yang sudah terisi.

## 6. Perubahan kontrak (SAV-55 review)

Untuk penyelarasan istilah dengan tim Creative, kontrak API dan database mengganti nama `Editor` menjadi `PIC Produksi` tanpa mengubah aturan validasi maupun perilaku endpoint (route lama sudah dihapus dan mengembalikan `404`):

| Elemen | Nama Lama | Nama Baru |
|---|---|---|
| Kolom tabel `contents` | `contents.editor_account_id` | `contents.pic_account_id` |
| Nilai `events.field` | `'editor_account_id'` | `'pic_account_id'` |
| Endpoint kandidat | `GET /api/creative-desk/editor-candidates` | `GET /api/creative-desk/pic-candidates` |
| Route name kandidat | `api.creative-desk.editor-candidates` | `api.creative-desk.pic-candidates` |
| Endpoint assign PIC | `PATCH /api/creative-desk/contents/{content}/editor` | `PATCH /api/creative-desk/contents/{content}/pic` |
| Route name assign PIC | `api.creative-desk.contents.editor.update` | `api.creative-desk.contents.pic.update` |
| Body payload assign PIC | `{"editor_account_id": <id\|null>}` | `{"pic_division_id": <id>, "pic_account_id": <id>}` |
| Key response workflow | `editor_account_id`, `editor_label`, `editor` | `pic_division_id`, `pic_division`, `pic_account_id`, `pic_label`, `pic` |
| Label kosong default | `"Belum ada Editor"` | `"Belum ada PIC Produksi"` |
| Kolom divisi PIC di konten | Belum ada | `contents.pic_division_id` (`NOT NULL`, FK ke `divisions.id`) |
| Tanggal rencana mulai produksi | Belum ada | `contents.production_start_date` (`date`, nullable) |
| Penanda skrip H-3 di response workflow | Belum ada | `production_start_date`, `script_due_date`, `script_late` |
| Kunci PIC saat `Posted` | PIC dapat diganti bebas setiap tahap | `PATCH /pic` (dan `ContentWorkflowService::assertPicChangeAllowed()`) mengembalikan `422` bila mengubah `pic_account_id` / `pic_division_id` saat `Posted` |
