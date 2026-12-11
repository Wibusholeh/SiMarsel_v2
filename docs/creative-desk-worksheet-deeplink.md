# Kontrak Parameter Deep-Link Dashboard ke Worksheet Create Konten (SAV-33)

Dokumen ini menetapkan kontrak parameter query URL yang digunakan untuk meneruskan konteks filter dari **Dashboard CreativeDesk** (`/creative-desk/dashboard`) menuju **Worksheet Create Konten** (`/creative-desk/create-konten`) pada User Story `SAV-9` (sub-task `SAV-33`).

Kontrak ini selaras dengan kontrak filter bersama `SAV-3` / `SAV-16` ([docs/api/creative-desk-dashboard.md](api/creative-desk-dashboard.md)) serta definisi endpoint fitur `SAV-5` (`SAV-20`), `SAV-6` (`SAV-23`, `SAV-56`), `SAV-7` (`SAV-26`), dan `SAV-8` (`SAV-29`).

## Batas Tanggung Jawab

- **`SAV-33` (dokumen & modul kontrak ini):** Definisi nama parameter, tipe data, format nilai, identifier sumber data, serta pemetaan indikator Dashboard ke parameter deep-link Worksheet (`resources/js/pages/creativedesk/worksheet-deeplink.js`).
- **`SAV-32` (FE UI Dashboard):** Pemasangan tautan/aksi klik pada indikator Dashboard yang mendukung drilldown.
- **`SAV-46` (FE API Worksheet):** Pembacaan query URL saat `/creative-desk/create-konten` dibuka, validasi parameter masuk, penerapan filter awal ke Worksheet, mempertahankan parameter saat refresh, perilaku browser back, dan reset filter.
- **`SAV-34` (BE Consistency Tests):** Pengujian konsistensi hasil query antara indikator Dashboard dan Worksheet untuk kombinasi filter yang sama.

## 1. Tujuan Route & Prinsip Umum

- **URL Tujuan:** `/creative-desk/create-konten` (route name: `creative-desk.create-konten.index`). Tidak membuat halaman atau daftar konten baru.
- **Identifier Asli, Bukan Label:** Semua dimensi master wajib memakai identifier sumber data (`options.id`, `accounts.id`, `divisions.id`), **bukan** label tampilan (`"JadiASN"`, `"Editing"`, `"Budi PIC"`).
- **Tanpa Mapping Status Baru:** Tidak menambahkan nilai status produksi baru dan tidak menerjemahkan ulang aturan klasifikasi backend di frontend.
- **Hanya Parameter Relevan:** Setiap indikator hanya mengirim parameter yang benar-benar relevan dengan konteks indikator tersebut. Parameter kosong, bernilai `"Semua"`, atau tidak relevan **wajib dihilangkan** dari URL (jangan diisi nilai asumsi).
- **Filter Global Aktif Selalu Ikut:** Filter dimensi global yang sedang aktif (`apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) ikut membentuk angka indikator di backend (`contentsQuery` pada `SAV-23`/`SAV-26`), sehingga wajib diteruskan apa adanya agar hasil Worksheet sama dengan angka Dashboard. Indikator hanya boleh mengganti periode (rentang deadline) atau PIC Produksi dan divisi pada baris Kontribusi yang diklik, bukan membuang filter aktif. Satu pengecualian: drilldown Kontribusi PIC Produksi tidak meneruskan `statuses[]`, karena endpoint kontribusi mengabaikannya.
- **Timezone & Format Tanggal:** Seluruh parameter tanggal mengikuti timezone `Asia/Jakarta` (WIB) dengan format ISO `YYYY-MM-DD` (atau `YYYY-MM` untuk `month`).
- **Deduplikasi Array:** Nilai duplikat pada parameter array (`apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) dibuang sebelum serialisasi query.

## 2. Spesifikasi Parameter Query Deep-Link

| Parameter Query | Tipe Data | Format / Nilai Valid | Sumber Identifier | Catatan |
|---|---|---|---|---|
| `date_from` | `string` | `YYYY-MM-DD` (WIB) | Rentang tanggal efektif | Boleh tidak dikirim jika indikator bersifat open-ended ke belakang (khusus `deadline=overdue` sesuai `SAV-56`). |
| `date_to` | `string` | `YYYY-MM-DD` (WIB) | Rentang tanggal efektif | Batas akhir inklusif dalam WIB. |
| `month` | `string` | `YYYY-MM` (WIB) | Periode bulanan | Opsional; tidak boleh dikirim bersamaan dengan `date_from`/`date_to`. |
| `apps[]` | `string[]` | `options.id` (`app:<id>`, mis. `app:1`) | `options` (`key = 'app'`) | Terpisah dari tabel `platforms`. Kosongkan untuk semua Apps. |
| `types[]` | `string[]` | `'Video' \| 'Carousel' \| 'Singlepost'` | Domain `contents.type` | Peka huruf besar/kecil. Kosongkan untuk semua tipe. |
| `statuses[]` | `string[]` | `options.id` (`creative:<id>`, mis. `creative:1`) | `options` (`key = 'creative'`) | Memetakan `contents.production_status` (`Status Produksi`). Dikirim bila filter status global aktif. |
| `division_ids[]` | `integer[]` | Integer positif (`divisions.id`, mis. `1`) | `divisions.id` | Dikirim bila filter divisi global aktif. Pada drilldown **Kontribusi PIC Produksi**, diisi dari `division.id` baris yang diklik (`contents.pic_division_id`, bukan `accounts.division_id`) dan menggantikan filter divisi global. |
| `pic_ids[]` | `integer[]` | Integer positif (`accounts.id`, mis. `7`) | `accounts.id` (PIC Produksi) | Mengikuti kontrak filter bersama terbaru (#198): `editor_ids[]` diganti `pic_ids[]` dan tidak dibaca lagi. Termasuk akun nonaktif yang memiliki histori di `contents.pic_account_id`. Pada drilldown Kontribusi, `account_id` baris yang diklik menggantikan filter PIC global. |
| `deadline` | `string` | `'upcoming' \| 'due_today' \| 'overdue'` | Kunci kategori `SAV-6` (`SAV-23`) | Hanya untuk drilldown dari panel **Perlu ditindak sekarang** (`SAV-6`). |
| `queue_group` | `string` | `'script' \| 'editing' \| 'qc' \| 'revision' \| 'upload'` | Kunci kelompok `SAV-7` (`SAV-26`) | Hanya untuk drilldown dari panel **Antrean produksi** (`SAV-7`). |
| `pic_metric` | `string` | `'assigned' \| 'completed'` | Kunci metrik `SAV-8` (`SAV-29`: `assigned_count`, `completed_count`) | Menggantikan `editor_metric` (kontrak lama #201) agar konsisten dengan istilah PIC Produksi (#198); `editor_metric` tidak dibaca lagi. Memisahkan jumlah penugasan (`assigned`) dan jumlah produksi selesai (`completed`) pada drilldown **Kontribusi PIC Produksi**. Aturannya diterapkan **backend Worksheet**, bukan dihitung atau direkonstruksi di frontend: `assigned` = konten unik berdasarkan event `pic_account_id` (akun pada `events.to_value`, periode `events.at`), tanpa difilter lagi dengan PIC konten saat ini; `completed` = konten yang saat ini Posted, PIC dan divisi sesuai konten, periode berdasarkan deadline `upload_date` (bukan `production_done_at` atau tanggal publikasi aktual). Untuk kedua metrik, konten arsip tetap ikut agar hasil sama dengan angka kontribusi. Tidak ada parameter basis tanggal terpisah dan nama kolom database tidak dikirim lewat URL. |

## 3. Pemetaan Indikator Dashboard ke Parameter Worksheet

### A. Indikator yang Mendukung Drilldown

| Indikator Dashboard | Sumber Ticket | Parameter yang Dikirim | Parameter yang Tidak Dikirim | Aturan Khusus & Contoh URL |
|---|---|---|---|---|
| **Deadline Monitoring** (`Upcoming`, `Due Today`, `Overdue`) | `SAV-6` (`SAV-23`, `SAV-56`) | `deadline`, `date_from` (jika tidak `null`), `date_to` (jika tidak `null`), serta seluruh filter dimensi global aktif (`apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) | `month`, `queue_group`, `pic_metric` | Memakai `deadline_from` & `deadline_to` persis dari response `SAV-23` sebagai pengganti periode aktif. Untuk `overdue` (`SAV-56`), `deadline_from` bernilai `null` dan `deadline_to` adalah kemarin (`H-1` WIB), sehingga hanya `date_to` yang dikirim. Jika `deadline_from` dan `deadline_to` keduanya `null` (tidak ada irisan periode), drilldown **tidak tersedia** (`null`).<br>Contoh Upcoming: `/creative-desk/create-konten?deadline=upcoming&date_from=2026-12-02&date_to=2026-12-04&apps[]=app:1&types[]=Video`<br>Contoh Overdue: `/creative-desk/create-konten?deadline=overdue&date_to=2026-11-30&apps[]=app:1` |
| **Production Queue** (`script`, `editing`, `qc`, `revision`, `upload`) | `SAV-7` (`SAV-26`) | `queue_group`, periode aktif (`date_from` + `date_to`, atau `month`), serta seluruh filter dimensi global aktif (`apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) | `deadline`, `pic_metric` | Memakai `group.key` persis dari response `SAV-26` (`script`, `editing`, `qc`, `revision`, `upload`) tanpa menerjemahkan ulang ke `production_status` di frontend. Basis tanggal mengikuti `SAV-26` (`upload_date` dengan fallback `created_date`, belum `Posted`, tanpa arsip).<br>Contoh: `/creative-desk/create-konten?queue_group=revision&date_from=2026-12-01&date_to=2026-12-31&types[]=Video` |
| **Kontribusi PIC Produksi — Jumlah Penugasan** | `SAV-8` (`SAV-29`, #212) | `pic_ids[]` (`account_id` baris yang diklik), `division_ids[]` (`division.id` baris yang sama), `pic_metric=assigned`, periode aktif (`date_from` + `date_to`, atau `month`), serta `apps[]` dan `types[]` aktif | `deadline`, `queue_group`, `statuses[]`, serta filter PIC dan divisi global (digantikan baris yang diklik) | Satu baris adalah satu PIC Produksi pada satu divisi konten, dan satu PIC bisa muncul di lebih dari satu baris. Klik harus membuka konten pada baris itu saja, bukan seluruh konten PIC. Contoh: Ayu muncul di baris Creative (3) dan Marketing (2); klik angka 3 membuka tiga konten Creative, bukan lima konten Ayu. Divisi berasal dari `contents.pic_division_id`, **bukan divisi akun**; untuk `assigned`, divisi yang dipakai adalah divisi konten saat laporan dibuka, bukan divisi historis saat penugasan (event belum menyimpannya). Tautan baru diaktifkan di panel setelah backend Worksheet (`SAV-46`, `SAV-51`) menerapkan aturan `pic_metric`.<br>Contoh: `/creative-desk/create-konten?pic_ids[]=7&pic_metric=assigned&date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&division_ids[]=1` |
| **Kontribusi PIC Produksi — Jumlah Produksi Selesai** | `SAV-8` (`SAV-29`, #212) | Sama dengan Jumlah Penugasan, dengan `pic_metric=completed` | `deadline`, `queue_group`, `statuses[]`, serta filter PIC dan divisi global | Tetap terpisah dari `assigned`. Periode memakai deadline `upload_date` konten yang saat ini Posted, dan konten arsip tetap ikut (lihat parameter `pic_metric`).<br>Contoh: `/creative-desk/create-konten?pic_ids[]=7&pic_metric=completed&month=2026-12&division_ids[]=2` |

### B. Indikator yang Tidak Mendukung Drilldown

| Indikator Dashboard | Sumber Ticket | Status Drilldown | Alasan |
|---|---|---|---|
| **Ringkasan KPI / Target Kalender (agregat)** | `SAV-5` (`SAV-20`) | **Tidak didukung (`null`)** | Sumber data target berasal dari tabel agregat `calendar_plans`, bukan record konten satu-per-satu. |
| **Target KPI per Staff** | `SAV-5` (`SAV-20`) | **Tidak didukung (`null`)** | Sumber data target berasal dari tabel `kpis` dan tidak dibandingkan langsung dengan jumlah record Worksheet. |

## 4. Kontrak Modul Frontend (`worksheet-deeplink.js`)

Modul murni (tanpa DOM, tanpa `window.location`, tanpa routing) tersedia di `resources/js/pages/creativedesk/worksheet-deeplink.js`:

- `buildDeadlineDeepLink(category, globalFilter)`
- `buildQueueDeepLink(group, globalFilter)`
- `buildPicContributionDeepLink({ metric, accountId, divisionId }, globalFilter)` (`null` bila salah satu identifier tidak valid)
- `buildWorksheetDeepLink(indicator, payload, globalFilter)`
- `toWorksheetUrl(params)`

Setiap fungsi builder mengembalikan objek `{ path, params, query, url }` apabila indikator valid dan mendukung drilldown, atau `null` apabila indikator tidak mendukung drilldown (`calendar_target`, `individual_kpi`) maupun konteksnya tidak memiliki rentang/identifier valid.

## 5. Catatan Handover ke `SAV-46` & `SAV-34`

- **`SAV-46` (Worksheet FE API):** membaca query parameter di atas dari `window.location.search`, memvalidasi nilai terhadap master/kontrak tanpa membuat halaman gagal dimuat bila ada parameter tidak valid atau tidak didukung, menerapkannya sebagai filter awal Worksheet, dan tetap mengizinkan pengguna mengubah atau me-reset filter.
- **`SAV-32` (Dashboard UI):** sudah memakai builder modul ini. Kartu Deadline (`linkOf()` di `deadline.js`) dan baris Production Queue (`linkOf()` di `queue.js`) menjadi tautan biasa (`<a href>`) ke Worksheet hanya bila `count > 0` dan builder mengembalikan URL; selain itu tidak menjadi tautan. Panel target tidak diberi tautan.
- **Backend Worksheet (`SAV-46`, `SAV-51`):** `SAV-46` membaca dan meneruskan `pic_metric`, sedangkan **backend Worksheet yang menerapkan aturan metrik** (lihat parameter `pic_metric`). Untuk `assigned`, jangan memfilter lagi berdasarkan PIC konten saat ini. Untuk kedua metrik, konten arsip harus bisa muncul, sehingga perlu pengecualian dari daftar Worksheet biasa yang hanya menampilkan konten aktif.
- **`SAV-29` (BE Kontribusi PIC Produksi, #212):** kontrak di atas sudah mengikuti response `GET /api/creative-desk/dashboard/pic-contributions` (`account_id`, `division.id`, `assigned_count`, `completed_count`). `statuses[]` diabaikan endpoint tersebut.
- **`SAV-30` / `SAV-31` (panel Kontribusi):** memakai `buildPicContributionDeepLink` dengan `divisionId` dari `division.id` baris. Tautan diaktifkan setelah backend Worksheet mendukung kontrak ini.
- **`SAV-34` (BE Consistency Tests):** memverifikasi bahwa kombinasi parameter di atas (`apps[]`, `types[]`, `date_from`/`date_to`, `deadline`, `queue_group`, `statuses[]`, `pic_ids[]`, `pic_metric`, `division_ids[]`) menghasilkan himpunan konten yang konsisten dengan jumlah indikator Dashboard tanpa penghitungan ganda. Kasus yang perlu dicakup untuk Kontribusi: reassignment (penugasan lama tetap terhitung), satu PIC dengan beberapa divisi konten, konten arsip, dan periode masing-masing metrik.
