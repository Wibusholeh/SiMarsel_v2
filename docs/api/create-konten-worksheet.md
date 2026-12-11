# Kontrak API Create Konten: Worksheet CRUD & Validasi per Tipe

Kontrak backend untuk operasi Read daftar konten, Read detail konten, Create konten, dan Update konten pada Worksheet Create Konten (`SAV-11` / `SAV-51`).

Seluruh endpoint berada di bawah grup `creative-desk` dan middleware `auth` existing SiMarsel (**wajib login**). Semua akun yang login boleh membuat dan mengubah konten; tidak ada pembatasan divisi pada Create (lihat aturan 4). Aturan sesi dan CSRF mengikuti [authentication.md](authentication.md).

## 1. Hasil Audit Existing & Sumber Aturan Validasi (Technical Note 1)

Audit sebelum implementasi pada backend dan UI Worksheet FE di upstream:

- **Model & Relasi (`SAV-36`, `SAV-48`):** `App\Models\Content` sudah menyediakan scope `active()`, `archived()`, `withWorksheetRelations()`, dan `forWorksheet()`, serta relasi ke `Option` (`appOption`, `talentStatusOption`, `talentNameOption`, `productionStatusOption`) `Account` (`marketingUser`, `pic`, `publisher`), dan `Division` (`picDivision`).
- **Endpoint Workflow Existing (`SAV-39`, `SAV-43`, PR `#198` `SAV-55`):** `ContentWorkflowController` dan `ContentWorkflowService` sudah menangani `GET /contents/{content}/workflow`, `PATCH /pic`, `PATCH /talent`, `PATCH /result-link`, `PATCH /deadline`, `PATCH /production-status`, dan `PATCH /talent-status`. Seluruh mutasi menggunakan `DB::transaction()` + `lockForUpdate()` dan menolak konten arsip dengan `422`.
- **Kontrak Filter Bersama (`SAV-3` / `SAV-16`):** `App\Support\CreativeDeskDashboardFilter` dan `App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest` menyediakan kontrak parameter `month` atau `date_from` + `date_to`, `apps[]`, `types[]`, `statuses[]`, `pic_ids[]` (`contents.pic_account_id`), `division_ids[]` (`contents.pic_division_id`) (timezone `Asia/Jakarta`). `WorksheetContentIndexRequest` mewarisi langsung `CreativeDeskDashboardFilterRequest` dan menambahkan `page` + `per_page` tanpa mengubah satu pun file modul Dashboard.
- **Sumber Aturan Form per Tipe:** `docs/create-konten-ui.md` (Bagian 2), `resources/js/pages/create-konten/state.js` (`createEmptyForm`, `validateContentForm`, `buildContentPayload`), dan schema `database/migrations/2026_11_25_100001_create_contents_table.php`.

## 2. Keputusan Desain

1. **Kolom periode filter daftar (`GET /contents`):** tanpa `deadline` atau `queue_group`, memakai `contents.created_date` dengan batas half-open `[dateFrom, nextDay)` (memanfaatkan index `contents_created_date_index`, konsisten dengan `CreativeDeskDashboardRepository::applyDatePeriod()`).
2. **Pagination:** mengikuti konvensi `TaskListRequest` (`page` minimal 1, `per_page` 1..100, default 15) dengan `LengthAwarePaginator` Laravel (`data`, `links`, `meta`) ditambah `meta.filter`, `meta.date_basis` (`created_date`, atau `upload_date` untuk tautan Dashboard), `meta.deadline`, dan `meta.queue_group`. Catatan: `meta.filter` selalu memuat periode filter bersama; untuk tautan `deadline` tanpa `date_from`/`date_to` isinya bulan berjalan, padahal yang berlaku hanya rentang kategori (periode efektif tidak dilaporkan terpisah).
   - **Pencarian judul dan deadline kosong (Worksheet):** `search` (opsional, maksimal 100 karakter, spasi di tepi dibuang, kosong = tanpa pencarian) memfilter `contents.title` yang memuat teks tersebut tanpa membedakan huruf besar kecil; `%` dan `_` dicari apa adanya. `deadline=none` menampilkan konten aktif yang belum `Posted` dan belum punya `upload_date`; karena tidak punya `upload_date`, periodenya tetap `created_date` (`meta.date_basis = created_date`). Keduanya bisa digabung dengan filter lain dan menjadi bagian dari `meta.total`; `meta.search` mengembalikan teks yang dipakai.
   - **Tautan Dashboard (`SAV-33`):** `deadline` (`upcoming`, `due_today`, `overdue`) memfilter `contents.upload_date` pada rentang kategori `CreativeDeskDashboardDeadlineService::categoryRange()` yang dipersempit `date_from`/`date_to` bila dikirim, hanya konten belum `Posted` (`CreativeDeskDashboardRepository::applyNotPostedStatus()`); `deadline=overdue` boleh hanya dengan `date_to`. `queue_group` (`script`, `editing`, `qc`, `revision`, `upload`) memakai pengelompokan Antrean produksi (`CreativeDeskDashboardProductionQueueService::GROUP_SEMANTICS`) dengan periode `upload_date` dan fallback `created_date`. Keduanya tidak boleh dikirim bersamaan (`422`). Filter dimensi global tetap berlaku. `pic_metric` (`assigned` | `completed`, kontrak `SAV-29`/#212) belum didukung; aturan metrik ada di `docs/creative-desk-worksheet-deeplink.md` dan diterapkan di `SAV-46`/`SAV-51`.
   - **Drilldown Kontribusi PIC Produksi (`SAV-8` / `SAV-29`, kontrak `SAV-33`):** `pic_metric=assigned|completed` memakai query repository yang sama dengan `GET /api/creative-desk/dashboard/pic-contributions`, sehingga jumlah baris Worksheet sama dengan `assigned_count` atau `completed_count` baris yang diklik. `assigned`: konten unik yang punya event `pic_account_id` dengan `events.to_value` = akun di `pic_ids[]` dan `events.at` dalam periode, tanpa memfilter PIC konten saat ini (penugasan lama tetap terhitung). `completed`: konten yang saat ini `Posted`, periode `upload_date`, PIC dan divisi sesuai konten. Divisi mengikuti `contents.pic_division_id`. Kedua metrik menyertakan konten arsip, dan `statuses[]` diabaikan seperti pada endpoint kontribusi. `pic_metric` tidak boleh digabung dengan `deadline` atau `queue_group` (`422`), dan `pic_ids[]`/`division_ids[]` boleh kosong (artinya semua PIC atau divisi, sama seperti endpoint kontribusi). `meta.date_basis` bernilai `assignment_event_at` (`assigned`) atau `upload_date` (`completed`).
3. **Field milik endpoint workflow lain:** ditolak dengan `422` disertai pesan yang menunjuk endpoint yang benar agar aturan bisnis `SAV-12`, `SAV-13`, dan `SAV-55` tidak terlewati atau terduplikasi:
   - Create (`POST /contents`): menolak `published_date`, `talent_name`, `link`, `link_at`. Create justru **menerima** `pic_division_id` + `pic_account_id` (wajib) dan `upload_date` (opsional), lihat poin 4.
   - Update (`PATCH`/`PUT /contents/{content}`): menolak `pic_account_id`, `pic_division_id`, `published_date`, `talent_name`, `link`, `link_at`, `upload_date`, `production_status`, `talent_status`, serta `type` (immutable).
   - **PIC hanya dapat diubah lewat `PATCH /contents/{content}/pic`**, sehingga penguncian PIC dan divisi PIC selama `Posted` (`ContentWorkflowService::assertPicChangeAllowed()`) berlaku juga untuk Edit Konten.
4. **Status awal dan PIC saat Create (tanpa hardcode ID/label):**
   - `production_status` (Status Produksi) opsional; bila kosong diisi opsi aktif `options.key = 'creative'` ber-semantic `Script` (Skrip). `talent_status` (Status Talent) opsional untuk semua tipe (`Video`, `Carousel`, `Singlepost`); bila kosong tetap `null` (tidak ada nilai awal otomatis), dan bila dikirim harus opsi aktif `options.key = 'talent'`. Bila master tidak punya opsi tersebut, Create ditolak `422`.
   - `production_status` awal tidak boleh `Ready` atau `Posted` (`422`), karena keduanya mengisi `production_done_at`, `published_date`, dan kredit KPI yang dimiliki `PATCH /production-status`.
   - Semua akun yang login boleh membuat konten; tidak ada pengecekan divisi pada Create.
   - **PIC wajib saat Create.** `pic_division_id` dan `pic_account_id` divalidasi sama dengan `PATCH /pic`: divisi Marketing atau Creative, akun aktif, dan akun berasal dari divisi yang dipilih. Event `pic_account_id` (`from_value = null`) ditulis lewat `ContentWorkflowService::recordPicAssignment()` di transaksi yang sama, sehingga konten baru masuk riwayat penugasan.
   - **`upload_date` (deadline awal) opsional.** Bila diisi (`YYYY-MM-DD`), disimpan lewat `ContentWorkflowService::updateDeadline()` di transaksi yang sama sebagai penetapan deadline pertama (event `upload_date`, `from_value = null`, tanpa alasan). Perubahan berikutnya tetap lewat `PATCH /deadline`.
   - Create memanggil `ContentWorkflowService::syncScriptReadyAt()` dengan semantic Status Produksi awal: `script_ready_at` terisi bila konten dibuat sudah melewati tahap `Script`, selain itu kosong. Setelah Create, `script_ready_at` hanya berubah lewat `PATCH /production-status` (aturan SAV-55).
5. **Nomor konten (`type_no`):** opsional (integer >= 1) dan unik per `(type, type_no)` mengikuti unique index `contents_type_no_unique`. Bila tidak dikirim, backend mengisi nomor berikutnya per tipe (maksimum + 1) di dalam transaksi. Jika dua Create bersamaan mengambil nomor yang sama, Create diulang sampai 3 kali; bila tetap bentrok, respons `422` pada `type_no`, bukan error server.
6. **Detail & Riwayat (`GET /contents/{content}`):** membaca konten aktif maupun arsip (`200 OK`) dan memuat `assignment_history`, `deadline_history`, `production_status_history`, serta `published_date_history` (koreksi tanggal publikasi: `from_value`, `to_value`, `user_id`, `actor_fullname`, `at`; terbaru lebih dulu; `[]` bila belum ada koreksi) langsung melalui `ContentWorkflowService::show()` dan `ContentWorkflowResource` tanpa membuat mekanisme History baru.

## 3. Daftar Endpoint

| Method | Endpoint | Route Name | Fungsi |
|---|---|---|---|
| `GET` | `/api/creative-desk/contents` | `api.creative-desk.contents.index` | Daftar konten aktif (`archived = false`) dengan filter SAV-16 & pagination |
| `POST` | `/api/creative-desk/contents` | `api.creative-desk.contents.store` | Membuat konten baru (`Video`, `Carousel`, atau `Singlepost`) |
| `GET` | `/api/creative-desk/contents/{content}` | `api.creative-desk.contents.show` | Detail lengkap konten (aktif maupun arsip) + riwayat workflow existing |
| `PATCH` / `PUT` | `/api/creative-desk/contents/{content}` | `api.creative-desk.contents.update` | Pembaruan parsial field Worksheet konten aktif |

## 4. Aturan Validasi per Tipe Konten

| Field | Video | Carousel | Singlepost | Sumber |
|---|---|---|---|---|
| `title` | Wajib (Create), opsional (Update), string max 5000 | Sama | Sama | Schema `NOT NULL` + FE `validateContentForm` |
| `app` | Wajib (Create), opsi aktif `options.key = 'app'` | Sama | Sama | Schema FK + FE `validateContentForm` |
| `type` | Wajib (Create: `Video`/`Carousel`/`Singlepost`), dilarang diubah saat Update | Sama | Sama | Schema + `docs/create-konten-ui.md` |
| `type_no` | Opsional integer >= 1, unik per `(type, type_no)`; kosong = nomor berikutnya per tipe | Sama | Sama | Schema `contents_type_no_unique` |
| `created_date` | Opsional `YYYY-MM-DD` (default hari ini WIB) | Sama | Sama | Schema `NOT NULL` |
| `production_start_date` | Opsional `YYYY-MM-DD`/`null`, tanggal rencana mulai produksi (dasar `script_due_date` = H-3 dan `script_late`) | Sama | Sama | PR `#198` (`SAV-55`) |
| `production_status` | Opsional (Create; kosong = semantic `Script`), opsi aktif `options.key = 'creative'` selain `Ready`/`Posted`; Update lewat `PATCH /production-status` | Sama | Sama | Schema `NOT NULL` FK + PR `#198` |
| `talent_status` (Status Talent) | Opsional (Create; kosong = `null`), opsi aktif `options.key = 'talent'`; Update lewat `PATCH /talent-status` | Opsional, sama seperti Video | Opsional, sama seperti Video | `docs/create-konten-ui.md` + `state.js` |
| `pic_division_id`, `pic_account_id` | Wajib (Create), aturan sama dengan `PATCH /pic`; Update lewat `PATCH /pic` | Sama | Sama | Review `SAV-51` |
| `upload_date` | Opsional (Create), `YYYY-MM-DD`, dicatat sebagai deadline pertama; Update lewat `PATCH /deadline` | Sama | Sama | Review `SAV-51` |
| `priority` | Opsional (default `priority:1`), opsi aktif `options.key = 'priority'` | Sama | Sama | Schema default + `state.js` |
| `notes` | Opsional string/null max 10000 | Sama | Sama | Schema nullable + `state.js` |
| `sheet` | Opsional object: `concept`, `stages[]`, `caption_tiktok`, `caption_instagram` | Opsional object: `theme`, `slides[]`, `caption_instagram` | Opsional object: `reference`, `visual_hook`, `image_direction`, `body_cta`, `caption_instagram` | `resources/js/pages/create-konten/state.js` |

Key `sheet` milik tipe lain ditolak dengan HTTP `422`.

## 5. Contoh Request & Response

### 5.1 `GET /api/creative-desk/contents`

Query parameter: `month=2026-12` (atau `date_from=2026-12-01&date_to=2026-12-31`), `apps[]=app:1`, `types[]=Video`, `statuses[]=creative:1`, `pic_ids[]=2`, `division_ids[]=1`, `search=promo` (pencarian judul), `per_page=15`, `page=1`. Tautan Dashboard: `deadline=overdue&date_to=2026-12-06` atau `queue_group=qc&date_from=2026-12-01&date_to=2026-12-31` (salah satu saja).

Response `200 OK`:
```json
{
    "data": [
        {
            "id": 1,
            "title": "Video Tips Belajar",
            "app": "app:1",
            "app_option": { "id": "app:1", "label": "JadiASN", "semantic": "" },
            "type": "Video",
            "type_no": 1,
            "created_date": "2026-12-07",
            "upload_date": null,
            "production_status": "creative:1",
            "status_label": "Status Produksi",
            "production_status_option": { "id": "creative:1", "label": "Script", "semantic": "Script" },
            "pic_division_id": null,
            "pic_division": null,
            "pic_account_id": null,
            "pic_label": "Belum ada PIC Produksi",
            "pic": null,
            "production_start_date": "2026-12-20",
            "script_due_date": "2026-12-17",
            "script_late": false,
            "production_done_at": null,
            "archived": false
        }
    ],
    "links": { "...": "..." },
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "date_basis": "created_date",
        "filter": { "mode": "month", "timezone": "Asia/Jakarta", "month": "2026-12" }
    }
}
```

### 5.2 `POST /api/creative-desk/contents`

Request (`Video`):
```json
{
    "title": "Video Tips Belajar",
    "app": "app:1",
    "type": "Video",
    "type_no": 1,
    "pic_division_id": 2,
    "pic_account_id": 5,
    "upload_date": "2026-12-20",
    "production_start_date": "2026-12-20",
    "sheet": {
        "concept": "Tempo cepat 30 detik",
        "stages": [
            { "id": "stage-1", "label": "Hook", "script": "Mulai belajar" }
        ],
        "caption_tiktok": "Caption TikTok",
        "caption_instagram": "Caption IG"
    }
}
```

Response: `201 Created` dengan `WorksheetContentDetailResource` (menyertakan seluruh relasi opsi, `pic`, `pic_division`, `talent`, `sheet`, serta `assignment_history`, `deadline_history`, `production_status_history`, `published_date_history`).

### 5.3 `PATCH /api/creative-desk/contents/{content}`

Request parsial:
```json
{
    "title": "Judul Diperbarui"
}
```

Response: `200 OK` dengan `WorksheetContentDetailResource` terbaru; field di luar payload tidak berubah.

## 6. Error Response

- `401 Unauthorized`: guest tanpa sesi login.
- `404 Not Found`: `{content}` tidak ditemukan.
- `419 Page Expired`: request tulis tanpa token CSRF valid.
- `422 Unprocessable Entity`: validasi filter/pagination gagal; field wajib kosong; opsi `app`/status/prioritas tidak aktif atau salah `key`; `type` tidak dikenal atau dicoba diubah saat update; `type_no` duplikat pada tipe sama; `talent_status` bukan opsi aktif `options.key = 'talent'`; key `sheet` tidak sesuai tipe konten; field milik endpoint workflow lain disertakan; `production_status` awal `Ready`/`Posted`; `production_start_date` tidak berformat `YYYY-MM-DD`; atau konten berstatus `archived = true` (`"Konten sudah diarsipkan dan tidak dapat diubah."`).

## 7. Skenario Pengujian (`tests/Feature/CreativeDesk/WorksheetContentTest.php`)

- Autentikasi `401` pada seluruh endpoint untuk guest.
- Daftar konten aktif (`archived = false`), tanpa duplikasi walau banyak `events`, seluruh filter SAV-16 individual & kombinasi, data kosong (`[]`), pagination, dan parameter invalid (`422`).
- Detail konten lengkap termasuk PIC Produksi + divisi, Talent, Link Hasil, deadline, label opsi, `sheet`, riwayat existing, konten arsip (`200`), dan tidak ditemukan (`404`).
- Create untuk `Video`, `Carousel`, dan `Singlepost` dengan validasi terpisah per tipe, penolakan opsi arsip/tidak valid, duplikat `(type, type_no)`, cross-type `sheet`, dan field milik endpoint lain.
- Update parsial (`PATCH`/`PUT`), immutability `type`, penolakan field milik endpoint workflow lain, dan proteksi konten arsip (`422` tanpa mengubah DB).
- Edit Konten tidak dapat mengubah PIC; `PATCH /pic` menolak perubahan PIC saat `Posted` dan data PIC tetap.
- `production_start_date` pada Create/Update beserta `script_due_date`/`script_late`, serta `script_ready_at` pada Create (kosong bila mulai di tahap `Script`, terisi bila mulai setelahnya).
- Create menolak status awal `Ready`/`Posted` (`422`) dan semua akun login (termasuk divisi `OPS`) boleh membuat konten.
- Status awal otomatis (Status Produksi = Skrip, Status Talent tetap kosong), PIC wajib dengan validasi sama seperti `PATCH /pic` plus event penugasan, deadline awal opsional dengan event `upload_date`, dan `type_no` otomatis per tipe.
- Nomor otomatis yang bentrok pada Create bersamaan diulang sampai 3 kali lalu `422` pada `type_no` (bukan error server); nomor pilihan klien yang bentrok langsung `422`.
- Daftar menerima `search` (judul), `deadline=none` (belum punya deadline), tautan Dashboard `deadline` (`upcoming`, `due_today`, `overdue` termasuk hanya `date_to`) dan `queue_group`, hasilnya sama dengan angka indikator Dashboard dan menolak kombinasi keduanya (`422`). Drilldown `pic_metric` (`assigned`/`completed`) sama dengan baris endpoint kontribusi, termasuk konten arsip.
- Detail memuat `published_date_history`: koreksi tanggal publikasi 5 → 9 Desember menampilkan tanggal lama, tanggal baru, pelaku, dan waktu perubahan (terbaru dulu), `[]` bila belum ada koreksi, dan riwayat tetap utuh setelah Edit Konten.
