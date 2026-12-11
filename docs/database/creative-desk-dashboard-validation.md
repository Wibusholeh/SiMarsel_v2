# Validasi Sumber Data dan Schema Dashboard CreativeDesk (SAV-15)

- **Parent User Story:** `SAV-3` (Dashboard Data Foundation & API Contract)
- **Subtask:** `SAV-15` (DB: Dashboard Data Source & Schema Validation)
- **Acuan Single Source of Truth:**
  - ERD To-Be final (`SAV-48`, PR #163, commit `2508d72`): [simarsel-erd.dbml](simarsel-erd.dbml) dan [create-konten-erd.md](create-konten-erd.md)
  - Schema migration dan seeder dasar (`SAV-10 / SAV-35`, PR #165, commit `87577ab`)
  - Migration `events.reason` nullable dan `events_content_field_index` (`SAV-13 / SAV-42`, PR #171, commit `d20d29e`)
  - Base branch tervalidasi: `dev` (`11ba7d5`, merge dengan `origin/dev` `d20d29e`)
- **Sifat pemeriksaan:** 100% read-only. Tidak menjalankan migration, backfill, perubahan constraint, atau pembuatan tabel baru.

---

## 1. Perintah Validasi Read-Only

Pemeriksaan otomatis disediakan melalui service `App\Services\CreativeDeskDashboardDataValidator` dan perintah Artisan:

```bash
php artisan creative-desk:validate-dashboard-data
php artisan creative-desk:validate-dashboard-data --json
php artisan creative-desk:validate-dashboard-data --connection=mariadb
```

Validator menjalankan 16 pemeriksaan read-only (konfigurasi timezone, ketersediaan tabel, kolom dan nullability, index dan unique/PK, foreign key dan kebijakan `ON DELETE`, keberadaan `events.reason` nullable dan `events(content_id, field)`, master `options`, master `accounts` dan `divisions`, konsistensi domain `contents`, integritas referensi logis `calendar_plans`/`kpis`, deteksi orphan, deteksi duplikat grain, pemeriksaan selisih sinkronisasi `calendar_plans.amount` vs `SUM(kpis.amount)` divisi Marketing berdasarkan asumsi sementara `DECISION-01`, retensi akun nonaktif, dampak kolom nullable, serta ringkasan volume baris).

---

## 2. Daftar Sumber Data Dashboard

Seluruh indikator Dashboard CreativeDesk membaca 7 tabel langsung pada database SiMarsel V2 tanpa tabel `users` terpisah dan tanpa duplikasi data konten:

| Tabel | Peran untuk Dashboard | Primary Key / Grain Unik | Referensi Utama |
|---|---|---|---|
| `accounts` | Master akun staff/PIC Produksi (aktif dan nonaktif berhistori) | `id` (`bigint unsigned`), unique `username` | `division_id -> divisions.id` (`SET NULL`) |
| `divisions` | Master divisi (`Marketing`, `Creative`, dst.) | `id` (`bigint unsigned`), unique `code_division`, `name` | Referensi target `accounts.division_id` |
| `options` | Master dropdown Apps (`key = 'app'`) dan status workflow (`script`, `talent`, `talentName`, `creative`, `qc`, `priority`) | `id` (`varchar(64)`), index `(key, archived, sort)` | Terpisah dari tabel `platforms` SiMarsel |
| `contents` | Sumber data konten (`Video`, `Carousel`, `Singlepost`), status produksi, deadline (`upload_date`), PIC Produksi (`pic_account_id`), dan publikasi | `id` (`bigint unsigned`), unique `(type, type_no)` | 6 FK ke `options.id` (`RESTRICT`), 3 FK ke `accounts.id` (`RESTRICT`), relasi logis `priority` ke `options(key='priority')` |
| `calendar_plans` | Target rencana kalender per `(app, type, date)`. Asumsi sementara (menunggu `DECISION-01`): untuk slot yang terhubung KPI, `calendar_plans.amount` diharapkan sama dengan `SUM(kpis.amount)` divisi Marketing pada slot yang sama; kalender juga dapat diedit manual, dan KPI divisi Creative tidak masuk ke `calendar_plans` | Composite PK `(app, type, date)` | Relasi logis `app` ke `options(key='app')` (tanpa FK fisik) |
| `kpis` | Target KPI individu per staff. Satu slot `(app, type, work_date)` memiliki lebih dari satu baris KPI (beberapa staff pada hari yang sama) adalah kondisi normal | `id` (`bigint unsigned`), unique `(user_id, app, type, work_date)` | FK `user_id -> accounts.id` (`RESTRICT`), relasi logis `app` ke `options(key='app')` |
| `events` | Histori aktivitas dan perubahan field konten (termasuk penugasan dan perubahan deadline dengan kolom `reason` nullable) | `id` (`bigint unsigned`), index `(content_id, at)`, `(content_id, field)` | FK `content_id -> contents.id` (`RESTRICT`), `user_id -> accounts.id` (`RESTRICT`) |

### Aturan Isolasi, Identitas Aktor, dan Timezone
- **Isolasi Apps:** Filter Apps Dashboard menggunakan `options.id` dengan `key = 'app'` (10 Apps default dari `CreativeDeskOptionSeeder`), terpisah dari `platforms.id` (13 baris pada `PlatformSeeder`).
- **Identitas Aktor dan Tanpa Mapping Akun Lama:** Mapping akun lama tidak diperlukan karena modul dibangun dari nol (greenfield) di database SiMarsel V2; seluruh referensi aktor (`contents.marketing_user_id`, `contents.pic_account_id`, `contents.published_by`, `kpis.user_id`, `events.user_id`) langsung merujuk ke `accounts.id` (`bigint unsigned`) tanpa tabel `users` terpisah maupun tabel mapping akun (rujuk [create-konten-erd.md](create-konten-erd.md) bagian 1 poin 2 dan `GAP-03`).
- **Timezone:** `APP_TIMEZONE` terverifikasi `Asia/Jakarta` agar batas tanggal periode, KPI, dan klasifikasi deadline (`Upcoming`, `Due Today`, `Overdue`) konsisten di WIB.

---

## 3. Hasil Pemeriksaan Relasi, Constraint, dan Index

### 3.1 Foreign Key Fisik (13 Relasi Terverifikasi)

Hasil pemeriksaan langsung pada `information_schema.REFERENTIAL_CONSTRAINTS` di MariaDB 13.0.2 (`sav15_validation_live` setelah migrasi pada base `dev`):

| Tabel | Kolom | Referensi | `DELETE_RULE` Aktual | Kesesuaian ERD To-Be |
|---|---|---|---|---|
| `accounts` | `division_id` | `divisions.id` | `SET NULL` | Sesuai |
| `contents` | `app` | `options.id` | `RESTRICT` | Sesuai |
| `contents` | `talent_status` | `options.id` | `RESTRICT` | Sesuai |
| `contents` | `talent_name` | `options.id` | `RESTRICT` | Sesuai |
| `contents` | `production_status` | `options.id` | `RESTRICT` | Sesuai |
| `contents` | `marketing_user_id` | `accounts.id` | `RESTRICT` | Sesuai |
| `contents` | `pic_account_id` | `accounts.id` | `RESTRICT` | Sesuai |
| `contents` | `published_by` | `accounts.id` | `RESTRICT` | Sesuai |
| `kpis` | `user_id` | `accounts.id` | `RESTRICT` | Sesuai |
| `events` | `content_id` | `contents.id` | `RESTRICT` | Sesuai |
| `events` | `user_id` | `accounts.id` | `RESTRICT` | Sesuai |

Tidak ditemukan aturan `ON DELETE CASCADE` pada seluruh relasi data Dashboard dan histori.

### 3.2 Relasi Logis Tanpa Foreign Key Fisik (3 Relasi)

Sesuai ERD To-Be `SAV-48`, tiga relasi berikut bersifat logis pada level aplikasi dan diperiksa secara eksplisit oleh validator:
1. `contents.priority` -> `options.id` dengan `key = 'priority'`
2. `calendar_plans.app` -> `options.id` dengan `key = 'app'`
3. `kpis.app` -> `options.id` dengan `key = 'app'`

Selain itu, validator memeriksa kecocokan domain `options.key` pada seluruh 6 kolom FK `contents` menuju `options.id` agar tidak terjadi referensi silang key (misalnya `contents.app` merujuk `script:1`).

### 3.3 Index dan Unique Constraint (14 Index Dasar + Index `events_content_field_index`)

- `options`: PK `(id)`, index `(key, archived, sort)`
- `contents`: unique `(type, type_no)`, index `(upload_date)`, `(created_date)`, `(app, type, archived)`, `(pic_account_id, archived)`, `(production_status, archived)`
- `kpis`: unique `(user_id, app, type, work_date)`, index `(app, type, work_date)`, `(upload_date)`
- `calendar_plans`: PK `(app, type, date)`, index `(date)`
- `events`: index `(content_id, at)` (`events_content_at_index`) dan index `(content_id, field)` (`events_content_field_index`, diterapkan lewat PR #171 `SAV-13 / SAV-42` dan diverifikasi wajib ada bersama kolom `events.reason` nullable pada cek `events_reason`).

---

## 4. Bukti Query Read-Only dan Pengujian Runtime

### 4.1 Query Pemeriksaan Foreign Key (`information_schema`)

```sql
SELECT rc.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, rc.DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
JOIN information_schema.KEY_COLUMN_USAGE k
  ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
 AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
 AND k.TABLE_NAME = rc.TABLE_NAME
WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
  AND rc.TABLE_NAME IN ('accounts', 'contents', 'kpis', 'events')
  AND k.REFERENCED_TABLE_NAME IN ('accounts', 'divisions', 'options', 'contents')
ORDER BY rc.TABLE_NAME, k.COLUMN_NAME;
```

Hasil pada MariaDB 13.0.2 (`sav15_validation_live`): 13 baris cocok 100% dengan tabel di Bagian 3.1 (12 `RESTRICT`, 1 `SET NULL`, 0 `CASCADE`).

### 4.2 Query Pemeriksaan Selisih (Drift) `calendar_plans.amount` vs `SUM(kpis.amount)` Divisi Marketing (Asumsi Sementara `DECISION-01`)

```sql
SELECT
  mk.app,
  mk.type,
  mk.work_date,
  cp.amount AS plan_amount,
  mk.marketing_kpi_sum,
  (cp.amount - mk.marketing_kpi_sum) AS drift
FROM (
  SELECT
    k.app,
    k.type,
    k.work_date,
    SUM(k.amount) AS marketing_kpi_sum
  FROM kpis k
  JOIN accounts a ON a.id = k.user_id
  JOIN divisions d ON d.id = a.division_id
  WHERE UPPER(TRIM(d.code_division)) = 'MKT'
  GROUP BY k.app, k.type, k.work_date
) mk
LEFT JOIN calendar_plans cp
  ON cp.app = mk.app
 AND cp.type = mk.type
 AND cp.date = mk.work_date
ORDER BY mk.work_date, mk.app, mk.type;
```

Hasil pada dataset uji MariaDB 13.0.2 (`sav15_validation_live`):
- Slot `('app:1', 'Video', '2026-11-30')`: 2 baris KPI Marketing (`2 + 3 = 5`) + 1 baris KPI Creative (`4`, tidak dihitung ke kalender) dibanding `calendar_plans.amount = 5` -> `drift = 0`.
- Slot `('app:2', 'Carousel', '2026-12-01')`: 2 baris KPI Marketing (`2 + 4 = 6`) dibanding `calendar_plans.amount = 4` -> `drift = -2`.

| `app` | `type` | `work_date` | `plan_amount` | `marketing_kpi_sum` | `drift` |
|---|---|---|---:|---:|---:|
| `app:1` | `Video` | `2026-11-30` | `5` | `5` | `0` |
| `app:2` | `Carousel` | `2026-12-01` | `4` | `6` | `-2` |

Subquery `mk` juga kompatibel penuh dengan mode ketat `ONLY_FULL_GROUP_BY` pada MySQL/MariaDB.

### 4.3 Ringkasan Hasil Eksekusi Live

1. **Runtime SQLite lokal pra-migrasi (`database/database.sqlite`, tanpa mengubah DB):**
   - Hasil: `EXIT=1` (`2 PASS, 1 WARN, 1 FAIL, 12 SKIP`).
   - Temuan: 5 tabel CreativeDesk (`options`, `contents`, `kpis`, `calendar_plans`, `events`) belum dimigrasi pada file lokal; `accounts` memiliki 5 baris (2 akun dengan `division_id = NULL`) dan `divisions` memiliki 1 baris (divisi `Creative` belum tersedia).
   - Bukti read-only: SHA-256 `database/database.sqlite` sebelum dan sesudah identik (`150ab6c1250fb7b701e54a0c5c74f23abf466c15d6c51c99a78a5a49c4e64c0e`).
2. **MariaDB 13.0.2 disposable (`sav15_validation_live`, setelah `migrate:fresh --seed` + `PlatformSeeder` pada `dev` `11ba7d5`):**
   - Hasil: `EXIT=0` (`14 PASS, 1 WARN, 0 FAIL, 1 SKIP`).
   - `events_reason` berstatus **`PASS`** (`events.reason nullable dan index events(content_id, field) tersedia` dari PR #171).
   - `1 WARN`: `divisions` kosong (0 baris) dan 1 akun default `manager` dengan `division_id = NULL`.
   - `1 SKIP`: pemeriksaan selisih `calendar_plans` vs `SUM(kpis.amount)` Marketing (`asumsi DECISION-01`) dilewati dengan alasan eksplisit karena divisi `Marketing` belum tersedia di `divisions`.
3. **MariaDB 13.0.2 disposable dengan data sinkron (divisi `MKT` & `CRT`, 2 KPI Marketing `2 + 3 = 5` + 1 KPI Creative `4` pada `app:1/Video/2026-11-30`, `plan = 5`):**
   - Hasil: `EXIT=0` (`13 PASS, 3 WARN, 0 FAIL, 0 SKIP`).
   - Cek sinkronisasi berstatus **`PASS`** (`1 slot KPI Marketing selaras dengan calendar_plans.amount (0 selisih, asumsi DECISION-01)`).
4. **MariaDB 13.0.2 disposable dengan data drift (penambahan slot `app:2/Carousel/2026-12-01` dengan `plan = 4` vs 2 KPI Marketing `2 + 4 = 6`):**
   - Hasil: `EXIT=0` (`12 PASS, 4 WARN, 0 FAIL, 0 SKIP`).
   - Cek sinkronisasi berstatus **`WARN`**: `1 dari 2 slot KPI Marketing berbeda dari calendar_plans.amount (asumsi DECISION-01); contoh: app:2/Carousel/2026-12-01 (plan=4, kpi_mkt=6)`.
   - Database disposable `sav15_validation_live` dihapus kembali setelah seluruh uji selesai (database `simarsel` dan `simarsel_testing` tidak disentuh).

---

## 5. Temuan Gap, Keputusan Terbuka, dan Catatan Dampak Dashboard

| ID | Kategori | Temuan Aktual | Dampak ke Dashboard | Pemilik / Tiket |
|---|---|---|---|---|
| `GAP-01` | **Terselesaikan (PR #171)** | Kolom `events.reason` (`text` nullable) dan index `events_content_field_index` (`content_id, field`) telah diterapkan di `dev` (`d20d29e`). Validator kini mengembalikan **`FAIL`** (bukan `WARN`) jika kolom `events.reason` atau index `events(content_id, field)` hilang maupun jika `reason` tidak nullable. | Schema histori deadline sudah selaras 100% dengan ERD To-Be `SAV-48`. Environment yang belum menjalankan migration PR #171 akan langsung ditandai `FAIL` oleh validator. | `SAV-13` / `SAV-42` (merged PR #171) |
| `DECISION-01` | **Perlu keputusan `SAV-48`** | Belum ada ketetapan tertulis di ERD/spesifikasi To-Be apakah modul Create Konten di SiMarsel V2 tetap menerapkan mekanisme sinkronisasi otomatis `SUM(kpis.amount)` divisi Marketing ke `calendar_plans.amount` pada slot `(app, type, work_date)` (dengan dukungan edit manual kalender dan pengecualian KPI divisi Creative), atau mengelola keduanya dengan aturan sinkronisasi lain. | Menentukan apakah `calendar_plans.amount` diharapkan sama dengan turunan KPI Marketing (kecuali override manual) serta bagaimana Dashboard `SAV-20` menampilkan target kalender vs KPI individu saat terjadi selisih. Tidak boleh diasumsikan sendiri oleh tim Dashboard. | Tim Create Konten (`SAV-48` / `SAV-10`) |
| `NOTE-01` | Master divisi | `DatabaseSeeder` sengaja tidak mengisi tabel `divisions` (menjaga kompatibilitas `DivisionCrudTest`), dan `accounts.division_id` bersifat nullable. | Filter divisi dan kontribusi PIC Produksi (`SAV-16`, `SAV-29`) harus menangani daftar divisi kosong serta mengelompokkan akun `division_id = NULL` sebagai tanpa divisi secara eksplisit. Pemeriksaan sinkronisasi target otomatis `SKIP` bila divisi Marketing belum tersedia. | Operasional Master Divisi, `SAV-16`, `SAV-29` |
| `NOTE-02` | Hubungan `calendar_plans` dan `kpis` (asumsi sementara) | Asumsi sementara (menunggu `DECISION-01`): untuk slot yang terhubung KPI, `calendar_plans.amount` diharapkan sama dengan `SUM(kpis.amount)` divisi Marketing pada `(app, type, work_date)` (kalender juga bisa diedit manual, dan KPI divisi Creative tidak masuk ke `calendar_plans`). Satu slot memiliki >1 baris `kpis` (beberapa staff pada hari yang sama) adalah kondisi normal. | Di bawah asumsi sementara `DECISION-01`, Dashboard (`SAV-16` / `SAV-20`) tidak menjumlahkan `calendar_plans.amount` + KPI Marketing pada slot yang sama karena keduanya merepresentasikan target yang sama, dan tetap mengagregasi kedua tabel secara terpisah agar join 1-ke-banyak tidak menggandakan nilai kalender. Validator menandai pemeriksaan ini dengan label `asumsi DECISION-01` dan melaporkan selisih (`drift`) sebagai `WARN`. | `SAV-16`, `SAV-20`, `SAV-48` |
| `NOTE-03` | Akun nonaktif | Kebijakan `ON DELETE RESTRICT` mempertahankan referensi akun nonaktif (`accounts.is_active = false`) pada `contents`, `kpis`, dan `events`. | Query agregasi historis Dashboard tidak boleh menyaring keluar akun nonaktif agar angka KPI, realisasi, dan kontribusi PIC Produksi historis tetap akurat. | `SAV-16`, `SAV-20`, `SAV-29` |
| `NOTE-04` | Nilai nullable | `contents.upload_date`, `calendar_plans.amount`, dan `events.user_id` diizinkan `NULL` oleh ERD To-Be; `contents.pic_account_id` dan `contents.pic_division_id` `NOT NULL` sejak migrasi `2026_12_10_120000`. | Konten tanpa `upload_date` dikecualikan dari `Upcoming`/`Due Today`/`Overdue` (`SAV-23`); `calendar_plans.amount = NULL` dibedakan dari target `0` (`SAV-20`). | `SAV-20`, `SAV-23`, `SAV-26`, `SAV-29` |
| `NOTE-05` | Lingkungan runtime lokal | Database runtime lokal yang belum menjalankan `php artisan migrate` masih belum memiliki tabel Create Konten. | Jalankan `php artisan migrate` dan `CreativeDeskOptionSeeder` pada environment target, lalu jalankan ulang `php artisan creative-desk:validate-dashboard-data` hingga `0 FAIL`. | Deployment / Environment |

---

## 6. Rekomendasi Tindak Lanjut

1. **Konfirmasi `DECISION-01` bersama tim Create Konten (`SAV-48` / `SAV-10`):** Pastikan keputusan tertulis apakah mekanisme sinkronisasi otomatis `SUM(kpis.amount)` Marketing -> `calendar_plans.amount` tetap diterapkan di SiMarsel V2 sebelum finalisasi formula agregasi `SAV-20`.
2. **Fondasi Backend Dashboard (`SAV-16`):** Siap dikerjakan di atas base `dev` menggunakan 7 tabel sumber tervalidasi, filter Apps berbasis `options(key='app')`, timezone `Asia/Jakarta`, serta agregasi terpisah untuk `calendar_plans` dan `kpis`. Asumsi sementara (menunggu `DECISION-01`): Dashboard tidak menjumlahkan `calendar_plans.amount` + KPI Marketing pada slot yang sama karena diharapkan merepresentasikan target yang sama.
3. **Verifikasi Migrasi `SAV-13 / SAV-42` di Environment Target:** PR #171 (`events.reason` nullable dan `events_content_field_index`) sudah masuk ke `dev`, dan validator kini mengembalikan `FAIL` bila keduanya belum termigrasi. Pastikan seluruh environment target menjalankan seluruh migration hingga `2026_11_25_110000_add_reason_to_events_table`.
4. **Verifikasi Environment Staging/Shared:** Jalankan `php artisan creative-desk:validate-dashboard-data` setelah deployment migration `SAV-10 / SAV-35` dan `SAV-13 / SAV-42` pada staging/shared MySQL/MariaDB untuk memastikan seluruh 13 FK, 14 index dasar, `events.reason` + `events_content_field_index`, dan master `options` aktif sebelum integrasi FE Dashboard.
