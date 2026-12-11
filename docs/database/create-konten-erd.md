# Create Konten Database Design, ERD Alignment & Traceability Package

Story: `SAV-48` (Create Konten Database Design & ERD Alignment).
Subtask tercakup: `SAV-53` (Desain ERD To-Be), `SAV-54` (Review & Migration Readiness), `SAV-49` (Dokumentasi & Traceability Package).
Keterkaitan lintas tiket: `SAV-10` (`SAV-35`, `SAV-36`), `SAV-13` (`SAV-42`), `SAV-3` (`SAV-15` PR #151, `SAV-16`).

Dokumen ini menjadi sumber kebenaran desain database Create Konten pada SiMarsel V2 (MySQL InnoDB `utf8mb4`). Diagram DBML terintegrasi disimpan di [simarsel-erd.dbml](simarsel-erd.dbml).

## 1. Keputusan Arsitektur: Greenfield di SiMarsel V2 (SAV-35 / SAV-48) - Status: Disetujui

> **Status persetujuan:** keputusan membangun ulang modul Create Konten dari awal (greenfield) **sudah disetujui** (reviewer: Adib Najwan). Tindak lanjut: lanjut ke implementasi migration `SAV-10`/`SAV-35` dan `SAV-13`/`SAV-42` sesuai urutan di bagian 3.

Modul Create Konten dibangun dari awal (greenfield) dengan pusat data langsung di database MySQL SiMarsel V2 (`simarsel`). Dokumen ini memuat desain To-Be final tanpa backfill data eksternal:

1. **Langsung memakai tabel `accounts` SiMarsel:** seluruh referensi aktor (`marketing_user_id`, `pic_account_id`, `published_by`, `events.user_id`, `kpis.user_id`, `user_apps.user_id`, `footage.uploaded_by`) langsung mengacu pada `accounts.id` (`bigint unsigned`) dengan `ON DELETE RESTRICT`.
2. **Tanpa tabel mapping akun terpisah:** tidak diperlukan karena modul dibangun dari awal tanpa backfill data akun eksternal.
3. **Tanpa duplikasi autentikasi atau sesi:** login, session, role, dan divisi memakai tabel `accounts`, `roles`, `divisions`, dan `sessions` eksisting SiMarsel V2.
4. **Master Apps tetap di `options` (`key = 'app'`):** terpisah dari `platforms` SiMarsel agar tidak mencampur platform transaksi Markaz dengan daftar Apps produksi konten.
5. **Timezone diseragamkan ke `Asia/Jakarta` (`APP_TIMEZONE`):** semua kolom tanggal (`date`) memakai format `YYYY-MM-DD` dan kolom waktu (`datetime`/`timestamp`) memakai standar waktu SiMarsel.

## 2. Desain ERD To-Be & Resolusi Gap PR #151 (SAV-53)

### 2.1 Penetapan Keputusan Kunci

| Gap / Konflik | Keputusan Final To-Be | Alasan |
|---|---|---|
| `GAP-01`: 5 tabel inti belum ada di SiMarsel | Tambah 8 tabel Create Konten via Laravel migration (`options`, `contents`, `events`, `calendar_plans`, `kpis`, `user_apps`, `footage`, `drive_folders`) | Membuka blokir Dashboard (`SAV-15`/`SAV-16`) dan Create Konten (`SAV-10..14`) sekaligus. |
| `GAP-02`: Penamaan kolom PIC Produksi di `contents` | **Ditetapkan `contents.pic_account_id`** (`bigint unsigned not null`, FK `accounts.id` `RESTRICT`) | Diselaraskan lewat migrasi rename dari `editor_account_id` (`SAV-55 review`), konsisten menunjuk langsung ke `accounts.id` untuk assignment PIC Produksi. |
| `GAP-03`: Strategi integrasi akun `SAV-35` | **Greenfield langsung ke `accounts.id` (disetujui)**; semua kolom akun memakai FK `accounts.id` (`bigint unsigned`) | Modul dibangun dari awal, jadi tabel mapping akun terpisah tidak dibuat. |
| `GAP-04`: Master divisi `Marketing` / `Creative` dan `accounts.division_id` nullable | Disediakan `DivisionSeeder` standalone (`CRT` / `'Creative'` dan `MKT` / `'Marketing'`, idempoten via `updateOrCreate` berdasarkan `code_division`) di luar `DatabaseSeeder` (menjaga kompatibilitas `DivisionCrudTest` dan test Task eksisting); `accounts.division_id` tetap nullable | Menjaga isolasi test existing tanpa bentrok constraint unik `divisions.name`; otorisasi `SAV-55` dan dashboard memakai standar kode `MKT`/`CRT` yang sama |
| `GAP-05`: Kolom operasional & `ON DELETE CASCADE` berisiko | Seluruh kolom operasional lengkap di migration; semua FK akun & `events.content_id` memakai `ON DELETE RESTRICT` (kecuali `footage.content_id` `SET NULL`) | Mencegah penghapusan permanen konten atau akun menghapus History (`events`) dan target (`kpis`). |
| `GAP-06`: Timestamp ISO UTC vs `Asia/Jakarta` | Kolom `*_at` dan `events.at` memakai tipe `datetime`, tanggal memakai `date` (`YYYY-MM-DD`) dengan `APP_TIMEZONE=Asia/Jakarta` | Menghindari pergeseran tanggal jam 00:00 sampai 06:59 WIB pada laporan Dashboard dan KPI. |
| `GAP-07`: Kolom `events.reason` belum ada | Ditambahkan lewat migration `SAV-42` sebagai `text` nullable beserta index `(content_id, field)` | Mendukung pengisian deadline pertama (`reason = NULL`) dan perubahan deadline wajib alasan (`SAV-13`). |
| Inkompatibilitas FK MySQL (`ERROR 3780`) | Semua FK ke `accounts.id` memakai `foreignId()` (`bigint unsigned`), bukan `bigint` signed | Terbukti di MySQL 8.0: `bigint` signed ditolak dengan `ERROR 3780`. |
| Pengisian deadline pertama (`SAV-13` A.2-A.3) | `contents.upload_date` dibuat **`date` nullable** | Memungkinkan konten dibuat tanpa deadline lalu deadline diisi pertama kali dengan `from_value = NULL` dan `reason = NULL`. |

### 2.2 Data Dictionary Ringkas 8 Tabel To-Be

#### `options`
- `id` `varchar(64)` PK (format `app:1`, `script:1`, `talent:1`, `talentName:1`, `creative:1`, `qc:1`, `priority:1`)
- `key` `varchar(20)` NOT NULL (`app`, `talentName`, `script`, `talent`, `creative`, `qc`, `priority`)
- `label` `varchar(255)` NOT NULL
- `semantic` `varchar(50)` NOT NULL default `''`
- `sort` `int` NOT NULL default `0`
- `archived` `boolean` NOT NULL default `false`
- `category` `varchar(255)` NULL
- `created_at`, `updated_at` `timestamp` NULL
- Index: `(key, archived, sort)` (`options_key_archived_sort_index`)

#### `contents`
- `id` `bigint unsigned` PK auto_increment
- `title` `text` NOT NULL
- `app` `varchar(64)` NOT NULL, FK -> `options(id)` `RESTRICT`
- `type` `varchar(20)` NOT NULL (`Video`, `Carousel`, `Singlepost`)
- `type_no` `int unsigned` NULL
- `created_date` `date` NOT NULL
- `upload_date` `date` NULL (deadline konten)
- `production_start_date` `date` NULL (tanggal rencana mulai produksi, opsional)
- `talent_status` `varchar(64)` NULL, FK -> `options(id)` `RESTRICT`
- `talent_name` `varchar(64)` NULL, FK -> `options(id)` `RESTRICT` (model/on-camera, bukan akun)
- `production_status` `varchar(64)` NOT NULL, FK -> `options(id)` `RESTRICT` (UI label: Status Produksi)
- `priority` `varchar(64)` NOT NULL default `'priority:1'` (relasi logis ke `options(id)` `key='priority'`, tanpa FK)
- `link` `text` NULL (satu Link Hasil per konten)
- `notes` `text` NULL
- `sheet` `longtext` NULL (JSON worksheet per tipe konten)
- `marketing_user_id` `bigint unsigned` NULL, FK -> `accounts(id)` `RESTRICT`
- `pic_account_id` `bigint unsigned` NOT NULL, FK -> `accounts(id)` `RESTRICT`
- `pic_division_id` `bigint unsigned` NOT NULL, FK -> `divisions(id)` `RESTRICT`
- `script_ready_at`, `talent_done_at`, `production_done_at`, `link_at` `datetime` NULL
- `published_url` `text` NULL, `published_date` `date` NULL, `published_by` `bigint unsigned` NULL FK -> `accounts(id)` `RESTRICT`
- `archived` `boolean` NOT NULL default `false`
- `revision` `int unsigned` NOT NULL default `1`
- `created_at`, `updated_at` `timestamp` NULL
- Unique: `(type, type_no)` (`contents_type_no_unique`)
- Index: `upload_date`, `created_date`, `(app, type, archived)`, `(pic_account_id, archived)`, `(pic_division_id, archived)`, `(production_status, archived)`

#### `events`
- `id` `bigint unsigned` PK auto_increment
- `content_id` `bigint unsigned` NOT NULL, FK -> `contents(id)` **`RESTRICT`**
- `user_id` `bigint unsigned` NULL, FK -> `accounts(id)` **`RESTRICT`**
- `field` `varchar(255)` NOT NULL
- `from_value` `longtext` NULL
- `to_value` `longtext` NULL
- `reason` `text` NULL (ditambahkan pada `SAV-42`; `NULL` untuk event selain perubahan deadline existing)
- `at` `datetime` NOT NULL
- Index: `(content_id, at)` (`events_content_at_index`), `(content_id, field)` (`events_content_field_index`)

#### `calendar_plans`
- `app` `varchar(64)` NOT NULL (relasi logis ke `options(id)` `key='app'`, tanpa FK)
- `type` `varchar(20)` NOT NULL
- `date` `date` NOT NULL
- `amount` `int unsigned` NULL
- `color` `varchar(30)` NULL
- `created_at`, `updated_at` `timestamp` NULL
- PK: `(app, type, date)`
- Index: `date` (`calendar_plans_date_index`)

#### `calendar_plan_divisions`
- `id` `bigint unsigned` PK auto_increment
- `app` `varchar(64)` NOT NULL (relasi logis ke `options(id)` `key='app'`, tanpa FK)
- `type` `varchar(20)` NOT NULL
- `date` `date` NOT NULL
- `division_id` `bigint unsigned` NOT NULL, FK -> `divisions(id)` `RESTRICT`
- `amount` `int unsigned` NOT NULL
- `created_at`, `updated_at` `timestamp` NULL
- Unique: `(app, type, date, division_id)` (`calendar_plan_divisions_slot_division_unique`)
- Index: `(date, division_id)` (`calendar_plan_divisions_date_division_index`)
- Model: `App\Models\CalendarPlanDivision` (`division()` -> `BelongsTo` `Division`)

#### `kpis`
- `id` `bigint unsigned` PK auto_increment
- `user_id` `bigint unsigned` NOT NULL, FK -> `accounts(id)` **`RESTRICT`**
- `kpi_type` `varchar(20)` NOT NULL (`marketing` | `creative`), disimpan saat target dibuat agar perhitungan realisasi historis tidak berubah saat staff berpindah divisi
- `app` `varchar(64)` NOT NULL (relasi logis ke `options(id)` `key='app'`, tanpa FK)
- `type` `varchar(20)` NOT NULL
- `work_date` `date` NOT NULL (tanggal slot target, satu-satunya acuan periode target individu)
- `upload_date` `date` NOT NULL (diisi sama dengan `work_date` oleh `PUT /api/creative-desk/targets/individual`; bukan acuan periode terpisah)
- `amount` `int unsigned` NOT NULL
- `created_at`, `updated_at` `timestamp` NULL
- Unique: `(user_id, kpi_type, app, type, work_date)` (`kpis_user_kpi_type_app_type_work_date_unique`)
- Index: `(app, type, work_date)`, `upload_date`
- Aturan agregasi Dashboard (`SAV-15`): `kpis` dan `calendar_plans` memiliki grain berbeda; jangan langsung di-join untuk menjumlahkan target agar tidak terjadi double-counting.

#### `user_apps`
- `user_id` `bigint unsigned` NOT NULL, FK -> `accounts(id)` `RESTRICT`
- `app` `varchar(64)` NOT NULL, FK -> `options(id)` `RESTRICT`
- PK: `(user_id, app)`; Index: `app`

#### `footage`
- `id` `bigint unsigned` PK auto_increment
- `content_id` `bigint unsigned` NULL, FK -> `contents(id)` `SET NULL`
- `app` `varchar(64)` NOT NULL, FK -> `options(id)` `RESTRICT`
- `type` `varchar(20)` NOT NULL
- `kind` `varchar(10)` NOT NULL (`file` | `link`)
- `title` `text` NOT NULL
- `url` `text` NULL, `file_path` `varchar(500)` NULL, `mime` `varchar(100)` NULL, `size` `bigint unsigned` NULL
- `uploaded_by` `bigint unsigned` NULL, FK -> `accounts(id)` `RESTRICT`
- `created_at`, `updated_at` `timestamp` NULL
- Index: `(app, type)`, `content_id`

#### `drive_folders`
- `app` `varchar(64)` NOT NULL, FK -> `options(id)` `RESTRICT`
- `type` `varchar(20)` NOT NULL
- `url` `text` NOT NULL
- `created_at`, `updated_at` `timestamp` NULL
- PK: `(app, type)`

## 3. Checklist Review Teknis & Migration Readiness (SAV-54)

- [x] Seluruh PK dan FK akun memakai `bigint unsigned` selaras dengan `accounts.id` (`$table->id()`).
- [x] Tidak ada `ON DELETE CASCADE` pada `events.content_id`, `events.user_id`, `kpis.user_id`, maupun kolom akun di `contents`.
- [x] Grain unik `kpis(user_id, kpi_type, app, type, work_date)`, `calendar_plans(app, type, date)`, dan `contents(type, type_no)` terjaga.
- [x] Master Apps terisolasi pada `options(key = 'app')`, tidak tercampur dengan `platforms.id`.
- [x] Tidak mengubah tabel eksisting SiMarsel (`accounts`, `roles`, `divisions`, `tasks`, `transactions`, `promo_codes`, `calendar_events`).
- [x] Urutan migration aman terhadap dependensi FK:
  1. `options`
  2. `contents` (bergantung pada `options`, `accounts`)
  3. `events` (bergantung pada `contents`, `accounts`)
  4. `calendar_plans`
  5. `kpis` (bergantung pada `accounts`)
  6. `user_apps` (bergantung pada `accounts`, `options`)
  7. `footage` (bergantung pada `contents`, `options`, `accounts`)
  8. `drive_folders` (bergantung pada `options`)
  9. `events.reason` nullable + `events_content_field_index` (`SAV-42`)
- [x] Master default `options` dirancang disediakan lewat `CreativeDeskOptionSeeder` (idempoten, aman dijalankan berulang) pada implementasi `SAV-10`/`SAV-35`.
- [x] Master divisi `CRT` (`Creative`) dan `MKT` (`Marketing`) disediakan lewat `DivisionSeeder` standalone (tidak didaftarkan di `DatabaseSeeder`, idempoten via `updateOrCreate` berdasarkan `code_division`). **Catatan setup & deploy:** jalankan `php artisan db:seed --class=DivisionSeeder` saat setup/deploy, dan pastikan pada server eksisting kode divisi Creative serta Marketing bernilai `CRT` dan `MKT` (selaras dengan dashboard KPI dan kandidat PIC Produksi; helper dashboard/policy hanya mengenali `code_division` `CRT`/`MKT` tanpa fallback nama tampilan).
- [x] Strategi rollback: urutan `down()` membalik ketergantungan FK (`events.reason` -> `drive_folders` -> `footage` -> `user_apps` -> `kpis` -> `calendar_plans` -> `events` -> `contents` -> `options`), telah diverifikasi pada simulasi draft migration di SQLite dan MySQL 8.0 (implementasi migration dijalankan pada `SAV-10`/`SAV-35` dan `SAV-13`/`SAV-42`).

## 4. Matriks Traceability Requirement (SAV-49)

| Requirement / Ticket | Elemen Database Terkait | Status Verifikasi |
|---|---|---|
| `SAV-10` / `SAV-35` (Integrasi akun & master Apps) | Seluruh FK akun -> `accounts.id` (`bigint unsigned`, `RESTRICT`); master Apps -> `options(key='app')` | Terverifikasi desain; pendekatan greenfield disetujui, siap implementasi migration |
| `SAV-11` / `SAV-51` (Worksheet & 3 tipe konten) | `contents` (`type`, `type_no`, `sheet`, `options` FK), `CreativeDeskOptionSeeder` | Terverifikasi desain |
| `SAV-12` / `SAV-39` (PIC Produksi, divisi, Talent, 1 Link Hasil, Status Produksi) | `contents.pic_account_id` -> `accounts.id` (+ `divisions`), `contents.talent_name` -> `options(key='talentName')`, `contents.link`, `contents.production_status` | Terverifikasi desain |
| `SAV-13` / `SAV-42` / `SAV-43` (Deadline reason & History integrity) | `contents.upload_date` nullable, `events.reason` nullable, `events.content_id` `ON DELETE RESTRICT`, `events.user_id` `RESTRICT`, `contents.archived` | Terverifikasi desain |
| `SAV-14` / `SAV-45` (Filter konsisten Dashboard-Worksheet) | Index `contents(app, type, archived)`, `(pic_account_id, archived)`, `(production_status, archived)`, `upload_date`, `created_date` | Terverifikasi desain |
| `SAV-3` / `SAV-15` PR #151 (`GAP-01`..`GAP-07`) | Seluruh 5 tabel Dashboard (`options`, `contents`, `kpis`, `calendar_plans`, `events`), `pic_account_id`, `events.reason`, `RESTRICT` FK, `Asia/Jakarta` datetime | Selaras 100% dengan `CreativeDeskDashboardDataValidator` |

## 5. Penyelarasan Model Eloquent, Relasi & Query Worksheet (`SAV-10` / `SAV-36`)

Fondasi model Eloquent untuk modul Create Konten diimplementasikan pada tiga tabel inti Worksheet tanpa mengubah tabel atau model eksisting (`Account`, `CalendarEvent`):

### 5.1 Daftar Model & Relasi

| Model | Tabel | Konfigurasi Khusus | Relasi (Kolom -> Tujuan) | Scope Dasar |
|---|---|---|---|---|
| `App\Models\Option` | `options` | PK string non-incrementing (`id`), cast `sort` (`integer`), `archived` (`boolean`) | - | `forKey(string $key)`, `active()`, `archived(bool $archived = true)` |
| `App\Models\Content` | `contents` | Cast `created_date`, `upload_date`, `production_start_date`, `published_date` (`date:Y-m-d`); `sheet` (`array`, JSON); `script_ready_at`, `talent_done_at`, `production_done_at`, `link_at` (`datetime`); `archived` (`boolean`); `type_no`, `revision` (`integer`) | `appOption` (`app` -> `Option`), `talentStatusOption` (`talent_status` -> `Option`), `talentNameOption` (`talent_name` -> `Option`), `productionStatusOption` (`production_status` -> `Option`), `marketingUser` (`marketing_user_id` -> `Account`), `pic` (`pic_account_id` -> `Account`), `picDivision` (`pic_division_id` -> `Division`), `publisher` (`published_by` -> `Account`), `events` (`hasMany` `ContentEvent`, urutan terbaru `at DESC, id DESC`) | `active()`, `archived(bool $archived = true)`, `withWorksheetRelations()`, `forWorksheet()` |
| `App\Models\ContentEvent` | `events` | `$table = 'events'`, `$timestamps = false` (tabel hanya punya kolom `at`), cast `at` (`datetime`) | `content` (`content_id` -> `Content`), `actor` (`user_id` -> `Account`) | - |

### 5.2 Asumsi Terkonfirmasi & Catatan Desain

1. **Penamaan `ContentEvent`:** dipilih untuk menghindari bentrok dengan facade `Illuminate\Support\Facades\Event` dan membedakan dari `App\Models\CalendarEvent` (fitur jadwal terpisah).
2. **Penamaan relasi `Option` (`*Option`) dan `publisher`:** menghindari konflik nama atribut dan mencegah `toArray()` menimpa nilai kolom FK mentah (`app`, `talent_status`, `talent_name`, `production_status`, `published_by`).
3. **Referensi akun terverifikasi:** hanya kolom yang memiliki FK langsung ke `accounts.id` di migration (`marketing_user_id`, `pic_account_id`, `published_by`, `events.user_id`) yang dipetakan ke `Account`. Kolom `talent_name` dipetakan ke `Option`, bukan `Account`.
4. **Kolom `priority`:** dipertahankan sebagai string default `'priority:1'` tanpa relasi FK karena di schema `contents.priority` merupakan referensi logis tanpa foreign key.
5. **Anti-duplikasi Worksheet:** `Content::forWorksheet()` memakai `where('archived', false)` dan Eloquent eager loading (`with(...)` via query `WHERE IN` terpisah) tanpa `JOIN`, sehingga jumlah baris konten tidak pernah terduplikasi meski satu konten memiliki banyak `events`.
6. **Di luar scope `SAV-36`:** endpoint/controller/Form Request CRUD (`SAV-51`), aturan assignment/link hasil (`SAV-12`/`SAV-39`), logging deadline (`SAV-13`/`SAV-43`), model `calendar_plans`/`kpis`, serta relasi balik pada `Account`.
7. **Hasil audit layer aplikasi existing:**
   - Belum ada route, controller, Form Request, atau service CRUD untuk modul Create Konten di `routes/`, `app/Http/`, maupun `app/Services/`.
   - Akses existing ke tabel `options`, `contents`, dan `events` hanya bersifat read-only pada `App\Repositories\AccountRepository` (dipanggil oleh `App\Services\AccountService::delete()` untuk mencegah hapus akun yang masih direferensikan) dan `App\Services\CreativeDeskDashboardDataValidator` (validasi kesiapan data Dashboard).
   - Layer autentikasi pada `routes/web.php` dan `routes/api.php` memakai `middleware('auth')` berbasis session dengan `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession`, dan `ValidateCsrfToken` pada grup `api` (`bootstrap/app.php`, respons `401` JSON untuk guest `api/*`), yang akan dipakai oleh endpoint Create Konten pada `SAV-51`.
   - Subtask `SAV-36` tidak mengubah route, controller, Form Request, service, repository, maupun middleware autentikasi tersebut.
8. **Cast `contents.sheet` (`array`, JSON):** cast Eloquent pada `Content::casts()` hanya menangani encode/decode JSON untuk data Worksheet; validasi struktur field per tipe konten (`Video`, `Carousel`, `Singlepost`) ditangani pada `SAV-51`. Nilai mentah non-JSON yang ditulis langsung ke database di luar Eloquent terbaca sebagai `null` (perilaku bawaan `json_decode`).
9. **Cast tanggal `date:Y-m-d`:** `created_date`, `upload_date`, `production_start_date`, dan `published_date` memakai `date:Y-m-d` agar serialisasi `toArray()`/`toJson()` keluar sebagai `YYYY-MM-DD` tanpa pergeseran timezone `Asia/Jakarta` ke UTC, sementara akses atribut langsung tetap berupa `CarbonInterface`.

### 5.3 Hasil Pengujian Model (`CreateKontenModelAlignmentTest` & Live MariaDB)

- **Data normal:** seluruh 6 relasi `Option`, 3 relasi `Account`, relasi `events` + `actor`, serta seluruh cast `date:Y-m-d`/`datetime`/`boolean`/`integer` (termasuk serialisasi `toArray()`/`toJson()` tanpa pergeseran hari dan nilai `null`) terverifikasi di SQLite (PHPUnit) dan MariaDB 13.1.2 live (`test_sav36_live`, dihapus setelah uji).
- **Atribut `sheet` (JSON Worksheet):** simpan array bersarang (termasuk karakter non-ASCII, angka, boolean, list objek) menghasilkan string JSON valid (`json_validate` true), baca ulang via `find()`/`fresh()`/`forWorksheet()` mempertahankan struktur dan tipe identik, update parsial konsisten, `null` tersimpan `NULL` dan terbaca `null`, `[]` tersimpan `'[]'` dan terbaca `[]`, serta nilai mentah non-JSON terbaca `null` (terverifikasi di PHPUnit dan MariaDB live `test_sav36_sheet_live`, dihapus setelah uji).
- **Data kosong / relasi null:** `upload_date`, `talent_status`, `talent_name`, `marketing_user_id`, `published_by`, `events.user_id`, dan `events.reason` bernilai `null`, serta koleksi `events` kosong ditangani tanpa error.
- **Data tidak valid:** referensi FK ke `Option` atau `Account` yang tidak ada ditolak oleh constraint database (`QueryException` di SQLite dan MariaDB errno `1452`).
- **Anti-duplikasi Worksheet:** konten aktif dengan banyak event tetap menghasilkan jumlah baris tepat sama dengan jumlah konten aktif dan mengeksklusi konten `archived = true`.

## 6. Perubahan kontrak (SAV-55 review)

Migrasi `2026_12_07_110000_rename_editor_account_id_to_pic_account_id_on_contents_table.php` mengganti `contents.editor_account_id` -> `contents.pic_account_id` dan memperbarui `events.field` dari `'editor_account_id'` -> `'pic_account_id'` agar histori penugasan lama tetap terbaca utuh tanpa mengedit migrasi awal `create_contents_table`. Relasi Eloquent `Content::editor()` berubah menjadi `Content::pic()`.

Migrasi `2026_12_07_120000_add_pic_division_id_to_contents_table.php` menambahkan kolom nullable `contents.pic_division_id` (FK `divisions.id` `RESTRICT`, index `(pic_division_id, archived)` bernama `contents_pic_division_archived_index`) dan relasi `Content::picDivision()` tanpa melakukan backfill atas baris konten lama (tetap `NULL`).

Migrasi `2026_12_10_110000_rename_creative_status_to_production_status_on_contents_table.php` mengganti `contents.creative_status` -> `contents.production_status` (termasuk index `contents_production_status_archived_index`) dan memperbarui `events.field` dari `'creative_status'` -> `'production_status'`. Id opsi (`creative:1..7`) dan `options.key = 'creative'` tidak berubah.

Migrasi `2026_12_10_120000_make_pic_columns_required_on_contents_table.php` menjadikan `contents.pic_account_id` dan `contents.pic_division_id` `NOT NULL` (arahan atasan). Migrasi menolak berjalan (`RuntimeException`) bila masih ada konten tanpa PIC, alih-alih mengisi PIC secara asumsi; isi PIC lewat `PATCH /pic` lalu jalankan ulang.

Migrasi `2026_12_07_130000_add_production_start_date_to_contents_table.php` menambahkan kolom nullable `contents.production_start_date` (`date`) untuk tanggal rencana mulai produksi tanpa melakukan backfill atas baris konten lama (tetap `NULL`).

Migrasi `2026_12_07_150000_create_calendar_plan_divisions_table.php` menambahkan tabel `calendar_plan_divisions` (alokasi target bersama per divisi per slot `(app, type, date, division_id)` dengan FK `division_id -> divisions.id` `RESTRICT`), beserta model `App\Models\CalendarPlanDivision`.
