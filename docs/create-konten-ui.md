# Dokumentasi UI Modul Create Konten (SAV-37, SAV-38, SAV-40, SAV-44 & SAV-50)

Dokumen ini merangkum arsitektur komponen, aturan pemisahan field form, kontrol produksi & penugasan, dialog/input alasan perubahan deadline & panel History beserta integrasi API-nya, interaksi UI, serta skenario pengujian untuk halaman **Create Konten** di SiMarsel V2 (subtask `SAV-37` pada parent `SAV-11`, subtask `SAV-40` pada parent `SAV-12`, serta subtask `SAV-44` dan `SAV-50` pada parent `SAV-13`).

## 1. Struktur File & Komponen

- **Route:** `GET /creative-desk/create-konten` (`creative-desk.create-konten.index`) di [routes/web.php](../routes/web.php), dilindungi middleware `auth` SiMarsel.
- **Navigasi:** Section `CreativeDesk` dengan menu langsung `Dashboard` dan `Create Konten` di [app/View/Components/Sidebar.php](../app/View/Components/Sidebar.php), serta tombol tema Terang/Gelap khusus CreativeDesk di sidebar pada [resources/views/components/sidebar.blade.php](../resources/views/components/sidebar.blade.php).
- **Blade Views:**
  - [resources/views/pages/create-konten/index.blade.php](../resources/views/pages/create-konten/index.blade.php): Shell utama yang mengelola perpindahan tampilan `worksheet`, `form`, dan `detail` dengan dukungan tema Terang/Gelap (`localStorage`) dan transisi halus.
  - [resources/views/pages/create-konten/components/worksheet.blade.php](../resources/views/pages/create-konten/components/worksheet.blade.php): Daftar konten (tabel 10 kolom untuk Desktop + kartu responsif untuk Mobile), summary strip, bar filter dengan custom popover (Apps, Periode WIB, Status Produksi, Editor, Divisi, Deadline, Reset filter), pagination, dan 5 UI states.
  - [resources/views/pages/create-konten/components/form.blade.php](../resources/views/pages/create-konten/components/form.blade.php): Form Create & Edit untuk Video, Carousel, dan Singlepost, sticky right-rail **Resume konten** (progress kelengkapan + kerangka naskah/slide), validasi inline, dan dialog konfirmasi.
  - [resources/views/pages/create-konten/components/detail.blade.php](../resources/views/pages/create-konten/components/detail.blade.php): Tampilan detail baca untuk 3 tipe konten, banner arsip, info publikasi, slot kontrol produksi & penugasan, serta right-rail **Resume konten** dan **Riwayat Konten**.
- **Frontend State (Alpine.js):**
  - [resources/js/pages/create-konten/index.js](../resources/js/pages/create-konten/index.js): Komponen `createKonten`, koordinasi popover filter, perpindahan view, validasi submit, dan toast notifikasi (`showToast`).
  - [resources/js/pages/create-konten/state.js](../resources/js/pages/create-konten/state.js): Pure helper untuk filter, pembuatan payload terpisah per tipe, validasi form, perhitungan kelengkapan, dan format tanggal WIB.
  - [resources/js/pages/create-konten/fixtures.js](../resources/js/pages/create-konten/fixtures.js): Data awal UI yang mengikuti skema ERD To-Be (`editor_account_id`, `upload_date`, `production_status`, `talent_name`, `link`, `sheet`, `archived`, `events`).

## 2. Pemisahan Field Form per Tipe Konten

| Bagian | Video | Carousel | Singlepost |
|---|---|---|---|
| Metadata dasar | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Catatan produksi | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Tema Carousel | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Catatan produksi |
| Talent & Status Talent | Tersedia (model / on-camera, bukan akun) | Tidak ditampilkan (`null` di payload) | Tidak ditampilkan (`null` di payload) |
| Struktur isi | Info awal/konsep + baris dinamis **Naskah & tahapan Video** (skrip, link footage, catatan editing) | Baris dinamis **Daftar Slide Carousel** (teks slide, arahan visual) | Form statis tanpa tambah baris: Sumber/Referensi, Judul/Hook visual, Arahan Image, Isi & CTA |
| Caption | 2 kolom vertikal: **Caption TikTok** di atas, **Caption Instagram** di bawah | 1 kolom: **Caption Instagram** | 1 kolom: **Caption Instagram** |
| Mode Edit | Tipe konten terkunci (`Tipe terkunci`) | Tipe konten terkunci (`Tipe terkunci`) | Tipe konten terkunci (`Tipe terkunci`) |

## 3. Interaksi Utama & UI States

- **Custom Filter Popover:** Filter `Apps`, `Periode WIB` (preset + mini calendar), `Status Produksi`, `Editor`, `Divisi`, dan `Deadline` memakai popover bergaya kartu dengan indikator pilihan aktif, rotasi chevron, klik di luar untuk menutup, dan tombol `Escape`.
- **5 UI States Worksheet:** `loading` (skeleton), `empty` (belum ada konten), `empty-filter` (tidak ada hasil cocok + Reset), `not-found` (konten tidak ditemukan), dan `error` (pesan gangguan + tombol `Muat Ulang`).
- **Validasi & Konfirmasi Form:**
  - Field wajib `Apps` dan `Judul konten`, serta format tanggal `YYYY-MM-DD` divalidasi sebelum submit dengan banner error dan pesan inline.
  - Menghapus baris tahapan/slide yang sudah terisi memunculkan dialog konfirmasi `Hapus baris?`.
  - Menutup form yang sudah diubah memunculkan dialog konfirmasi `Tutup tanpa menyimpan?`.
- **Kontrol Produksi & Penugasan (`SAV-40`):**
  - **PIC Produksi Picker & Badge Divisi:** Popover pemilih PIC Produksi di Detail Konten menampilkan daftar kandidat dari backend (`options.editorCandidates`) beserta badge divisi (`Creative`, `Marketing`, `Tanpa Divisi`), tanpa menyaring eligibility sendiri di frontend. Menyediakan empty state *"Tidak ada kandidat Editor yang tersedia"*, tampilan rapi untuk PIC historis nonaktif (`Nonaktif`). PIC Produksi wajib terisi, sehingga tidak ada opsi *"Kosongkan penugasan"*; PIC hanya bisa diganti ke kandidat lain. Badge divisi juga tampil konsisten pada tabel Desktop, kartu Mobile Worksheet, dan right-rail Resume Konten.
  - **Talent (Model / On-Camera):** Kontrol ubah Talent (model/on-camera, bukan akun pengguna) dan **Status Talent** tersedia untuk semua tipe konten (Video, Carousel, Singlepost). Status Talent kosong (`null`, tampil "Belum ditetapkan") sampai dipilih; konten Video baru tetap diberi Talent awal `talentName:1`. Daftar final `Status Talent` adalah `Menunggu`, `Dijadwalkan`, `Berjalan`, `Selesai`, dan `Tidak Diperlukan` (nilai awal konten baru: kosong / `null`), dan boleh diubah bebas. Memilih Talent hanya mengubah `talent_name` dan tidak mengubah atau mengisi otomatis `Status Talent`.
  - **Link Hasil (1 kolom per konten):** Editor URL inline pada kartu `Link Hasil` yang mewajibkan awalan `http://` atau `https://` dengan hostname valid (menolak format tanpa `//` seperti `http:abc`), dilengkapi tombol `Buka`, serta isolasi pembaruan (tidak mengubah field konten lain).
  - **Status Produksi (`contents.production_status`):** Daftar final `Status Produksi` adalah `Script`, `Execution`, `Editing`, `QC`, `Revision`, `Ready`, dan `Posted` (7 tahap, nilai awal konten baru: `Script`, boleh diubah bebas tidak harus berurutan). Popover ubah `Status Produksi` tersedia di Detail Konten maupun langsung di daftar Worksheet (tabel Desktop dan kartu Mobile); konten arsip tetap read-only dan memilih status di Worksheet tidak membuka halaman Detail.
  - **Integrasi API PIC Produksi, Talent, Link Hasil & Status (`SAV-41`, kontrak [create-konten-workflow.md](api/create-konten-workflow.md) setelah `SAV-55`):**
    - Label UI "Editor" diganti **PIC Produksi**. Kandidat dimuat dari `GET /api/creative-desk/pic-candidates` tanpa filter eligibility di frontend.
    - `PATCH /contents/{id}/pic` selalu mengirim `{"pic_division_id", "pic_account_id"}`; divisi diambil dari `division_id` kandidat terpilih. FE tidak pernah mengirim `null` (PIC wajib).
    - `PATCH /talent`, `PATCH /talent-status`, `PATCH /result-link`, dan `PATCH /production-status` dipanggil dari Detail, Worksheet (popover status tabel/kartu), dan Edit Konten. Response `ContentWorkflowResource` menjadi sumber state terbaru, termasuk `assignment_history`, `production_status_history`, dan `published_date_history` pada panel Riwayat Konten.
    - Target `Posted` mewajibkan **Tanggal tayang (WIB)** (`published_date`, tidak boleh melebihi hari ini). Target selain `Posted` tidak mengirim `published_date`.
      - **Worksheet/Detail:** tidak ada input tanggal. Saat status diubah ke `Posted`, FE mengirim tanggal hari ini (WIB) otomatis, lalu menampilkan popup informasi bahwa tanggal tayang diisi hari ini dan dapat diubah di Edit Konten (tombol *Ubah di Edit Konten* membuka form konten tersebut).
      - **Edit Konten:** pemilih tanggal (kalender mini seperti Deadline, tanggal setelah hari ini dinonaktifkan) tampil selama status `Posted`, baik saat baru masuk `Posted` (default hari ini) maupun pada konten yang sudah `Posted`. Mengubah tanggal pada konten yang sudah `Posted` mengirim `PATCH /production-status` dengan status yang sama dan tanggal baru (backend hanya mencatat event `published_date`). Kembali ke `Posted` dari status lain memulihkan tanggal tersimpan, bukan menimpanya dengan hari ini.
    - Urutan simpan Edit Konten: jika status keluar dari `Posted`, status disimpan lebih dulu (PIC terkunci selama `Posted`); selain itu PIC/Talent/Status Talent/Link disimpan lebih dulu dan status (atau koreksi tanggal tayang) paling akhir. Kegagalan menghentikan request berikutnya dan state disinkronkan dengan perubahan yang sudah tersimpan.
    - Error: `422` ditampilkan per field (`pic_account_id`/`pic_division_id`, `talent_name`, `talent_status`, `link`, `production_status`, `published_date`, konten arsip), `403` menampilkan pesan aturan divisi dari `ContentPolicy` apa adanya, serta `401`/`419`/`404`/jaringan dengan pesan umum. Perubahan dari Worksheet yang gagal memunculkan toast.
    - Data contoh (`is_fixture`) tidak dikirim ke backend: PIC, Talent, dan Link Hasil ditolak dengan pesan *Data contoh*, sedangkan Status Produksi dan Status Talent hanya berlaku untuk data contoh pada test; daftar di aplikasi berasal dari backend.
    - Pengujian: `tests/Frontend/create-konten-workflow-api.test.mjs`.
  - **UI States Workflow:** Menyediakan state `saving` (indikator memuat), `empty` (tidak ada kandidat Editor), `error` (banner gagal + `Coba lagi`), dan `success` (toast notifikasi). Konten berstatus `archived` tetap read-only. Panel `Riwayat Konten` existing dipertahankan tanpa membuat panel riwayat assignment baru.
- **Deadline & Panel Riwayat Konten (`SAV-44`):**
  - **Detail Konten Read-Only & Kontrol Produksi di Paling Atas Edit Konten:** Halaman **Detail Konten** ditampilkan dalam mode baca (read-only, tanpa menghapus tile/informasi maupun tombol `Buka` tautan, dengan flag `detailEditable: false` agar mudah dibalikkan bila diperlukan). Seluruh kontrol produksi yang dapat diubah (**Editor & Divisi**, **Status Produksi**, **Deadline (WIB)** + **Alasan perubahan deadline**, **Talent & Status Talent**, serta **Link Hasil**) ditempatkan di bagian paling atas halaman **Edit Konten** agar mudah diakses. Dropdown ubah **Status Produksi** langsung pada tabel Desktop dan kartu Mobile di Worksheet tetap dipertahankan.
  - **Aturan Alasan Perubahan Deadline:** Pengisian deadline pertama kali tidak mewajibkan alasan dan dicatat ke `events` (`field = upload_date`, `from_value = null`, `reason = null`) dengan keterangan *"Deadline pertama kali ditetapkan"*. Perubahan deadline yang sudah terisi ke tanggal berbeda mewajibkan alasan (menolak kosong atau hanya spasi). Memilih tanggal yang sama dengan deadline saat ini tidak memproses perubahan baru.
  - **Panel Riwayat Konten Existing:** Menampilkan deadline lama, deadline baru, alasan perubahan, nama pelaku (beserta penanda `Nonaktif` untuk akun historis), dan waktu pencatatan, tanpa mengubah event History lain. Dilengkapi state `loading`, `empty`, `error` (+ `Coba lagi`), dan `success`.
  - **Catatan Integrasi Backend (`SAV-43` & `SAV-50`):**
    - Modul API [resources/js/pages/create-konten/api.js](../resources/js/pages/create-konten/api.js) memakai helper `http()`, `errorMessage()`, dan `validationErrors()` dari [resources/js/http.js](../resources/js/http.js) untuk memanggil `GET /api/creative-desk/contents/{content}/workflow` (memuat `upload_date` dan `deadline_history` saat Detail Konten dibuka) serta `PATCH /api/creative-desk/contents/{content}/deadline` (mengirim `{"upload_date":"YYYY-MM-DD"}` pada pengisian pertama tanpa mewajibkan `reason`, mengirim `{"upload_date":"YYYY-MM-DD","reason":"..."}` saat mengubah deadline existing, dan melewati request jika tanggal sama).
    - Frontend tidak menulis event History deadline secara lokal; seluruh entri `upload_date` pada panel **Riwayat Konten** dan nilai `upload_date` terbaru diambil langsung dari response backend (`data.deadline_history` dengan `actor_fullname` dari backend, `reason: null` / `is_initial: true` untuk penetapan pertama, dan format waktu WIB).
    - Penanganan error mencakup `422` (validasi `upload_date`, `reason`, dan konten arsip `content`), `404` (konten tidak ditemukan), `401`/`419` (sesi/CSRF), serta gangguan jaringan dengan tombol `Coba lagi`.
    - *Catatan gap:* `ContentWorkflowResource` (`SAV-43`) saat ini mengirim `actor_fullname` dan `user_id` pada `deadline_history` tanpa field `actor_is_active`; frontend menampilkan `actor_fullname` apa adanya dari backend tanpa lookup identitas mandiri, dan siap menampilkan penanda `Nonaktif` apabila backend menambahkan `actor_is_active: false`.
- **Batasan Scope (`SAV-37`, `SAV-40`, `SAV-44` & `SAV-50`):**
  - Integrasi API CRUD/filter daftar Worksheet merupakan scope `SAV-38` (`SAV-51`); integrasi API Editor/Link Hasil/Status Produksi merupakan scope `SAV-41` (`SAV-55`); deep-link Dashboard merupakan scope `SAV-46`.

## 3b. Integrasi API Worksheet (SAV-38)

Daftar, detail, Create, dan Update Worksheet membaca/menulis ke backend (`/api/creative-desk/contents`, kontrak di [docs/api/create-konten-worksheet.md](api/create-konten-worksheet.md)). Fixture hanya dipakai test (`createKonten({ contents })`).

- **Daftar:** `GET /contents?month|date_from&date_to&apps[]&types[]&statuses[]&pic_ids[]&division_ids[]&page&per_page=10`. Filter Apps, Tipe, Status Produksi, PIC, Divisi, dan Periode dikirim ke backend; ganti filter kembali ke halaman 1. Respons lama yang terlambat diabaikan (token request).
- **Periode:** preset (Hari ini, 7 hari terakhir, Bulan ini, Bulan lalu) dihitung dari tanggal WIB hari ini; kalender mendukung rentang custom (klik dua tanggal). Periode backend memakai `created_date`.
- **Opsi filter:** `GET /dashboard/filters` (Apps, Status Produksi, Divisi, PIC). Opsi terarsip hanya dipakai untuk label konten lama.
- **Detail & Riwayat:** `GET /contents/{id}`; `404` menampilkan state *tidak ditemukan*.
- **Create:** `POST /contents` (PIC Produksi wajib, divisi diambil dari PIC). Talent dan Status Talent yang dipilih dikirim setelahnya lewat `PATCH /talent` dan `/talent-status`; bila gagal, konten tetap tersimpan dan user diberi tahu.
- **Update:** `PATCH /contents/{id}` hanya berisi field Worksheet yang berubah (judul, Apps, prioritas, catatan, sheet); PIC, Talent, Link, Deadline, dan Status tetap lewat endpoint khususnya. Nilai tersimpan diambil dari respons server.
- **State:** loading, kosong, kosong karena filter, error (Muat Ulang), `422` per field di form, `401/403/5xx/jaringan` lewat `describeCreateKontenError`.
- **Filter dari backend & keterbatasan:** semua filter Worksheet dikirim ke `GET /contents`, sehingga total, halaman, dan daftar berasal dari backend. Pencarian judul dikirim sebagai `search` (diproses setelah pengguna berhenti mengetik, kembali ke halaman 1). Filter Deadline *Terlambat*, *Hari ini*, *Mendekat (3 hari)*, dan *Belum ditetapkan* dikirim sebagai `deadline=overdue|due_today|upcoming|none`, memakai hitungan backend yang sama dengan panel Deadline Dashboard (konten belum `Posted`). `overdue` hanya mengirim `date_to` periode (terbuka ke belakang). Saat filter Deadline selain *Belum ditetapkan* aktif, periode menyaring `upload_date`, bukan `created_date`; *Belum ditetapkan* tidak punya `upload_date` sehingga periodenya tetap `created_date`. Keterbatasan yang tersisa: rincian ringkasan selain total dihitung dari halaman ini, dan filter *Tanpa Divisi* dihapus karena API tidak mendukungnya.

## 4. Skenario Pengujian UI

1. **Akses, Navigasi & Kontrol UI (`tests/Feature/Web/CreateKontenPageTest.php`):**
   - Guest mengakses `/creative-desk/create-konten` -> redirect ke `/login`.
   - Manager & Employee login -> halaman merender sidebar `CreativeDesk` / `Create Konten`, tombol tema sidebar, root `x-data="createKonten"`, label `Status Produksi`, 3 tipe konten, `Resume konten`, `Riwayat Konten`, dialog konfirmasi, serta kontrol `SAV-40` (Editor Picker, empty state kandidat Editor, Status Produksi, Talent Model/On-Camera, dan 1 kolom Link Hasil).
2. **State, Filter, Payload & Workflow (`tests/Frontend/create-konten.test.mjs`):**
   - Filter berdasarkan tipe, pencarian kode/judul, Apps, Status Produksi, Editor, Divisi (termasuk `Tanpa Divisi`), dan Deadline.
   - Validasi menolak Apps kosong, Judul kosong, atau format deadline tidak valid.
   - Payload semua tipe membawa `talent_name` dan `talent_status` sesuai pilihan (Status Talent default `null`; Talent default `null` untuk Carousel dan Singlepost) serta tidak membawa field milik tipe lain.
   - Validasi URL `Link Hasil` menerima kosong (`null`) dan `http://`/`https://`, menolak format tidak valid; update Link Hasil tidak mengubah field konten lain.
   - Penugasan Editor hanya menerima kandidat yang ada di daftar backend (atau `null`), dan update `Status Produksi` hanya menerima status existing.
   - Update Talent dan Status Talent berlaku untuk semua tipe dan bisa dikosongkan.
- **SAV-38 (API):** buka Create Konten pada DB terisi: daftar, pagination, filter (Apps/tipe/status/PIC/divisi/periode), detail, Create (PIC wajib), Edit judul, state error (matikan API lalu Muat Ulang) dan kosong. Otomatis: `npm run test:frontend` (`create-konten-worksheet-api.test.mjs`).
