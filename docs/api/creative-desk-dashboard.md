# Kontrak API Dashboard CreativeDesk

Fondasi kontrak API, opsi master filter, parameter filter bersama, serta mekanisme query dasar untuk Dashboard CreativeDesk (`SAV-3` / `SAV-16`).

Semua endpoint Dashboard CreativeDesk berada di bawah middleware `auth` existing SiMarsel (**wajib login**, tanpa role atau permission baru). Aturan header, sesi, dan CSRF mengikuti [authentication.md](authentication.md).

Kontrak ini menjadi dasar bersama bagi endpoint fitur Dashboard berikutnya (`SAV-20`, `SAV-23`, `SAV-26`, `SAV-29`) dan tidak mencakup endpoint CRUD Worksheet Create Konten.

## Daftar Endpoint

| Endpoint | Route Name | Fungsi |
|---|---|---|
| `GET /api/creative-desk/dashboard/filters` | `api.creative-desk.dashboard.filters` | Mengambil opsi master filter global dan periode default Dashboard |
| `GET /api/creative-desk/dashboard/kpi` | `api.creative-desk.dashboard.kpi` | Mengagregasi target dan realisasi kalender (`calendar_plans`) serta KPI individu per staff (`kpis`) secara terpisah |
| `GET /api/creative-desk/dashboard/deadlines` | `api.creative-desk.dashboard.deadlines` | Mengklasifikasikan dan menghitung konten aktif pada kategori `Upcoming`, `Due Today`, dan `Overdue` |
| `GET /api/creative-desk/dashboard/production-queue` | `api.creative-desk.dashboard.production-queue` | Mengelompokkan dan menghitung antrean produksi aktif ke lima tahap (`Script`, `Editing`, `QC`, `Revision`, `Ready`) |
| `GET /api/creative-desk/dashboard/pic-contributions` | `api.creative-desk.dashboard.pic-contributions` | Kontribusi PIC Produksi: Jumlah Penugasan dan Jumlah Editing Selesai sebagai dua metrik terpisah (`SAV-29`) |

## Identifier Utama

| Dimensi | Sumber Tabel | Identifier yang Dikirim ke Filter | Catatan |
|---|---|---|---|
| Apps | `options` (`key = 'app'`) | `options.id` (contoh: `app:1`) | Terpisah dari tabel `platforms` SiMarsel. |
| Tipe Konten | Domain `contents.type` | `Video`, `Carousel`, `Singlepost` | Peka huruf besar/kecil. |
| Status Produksi | `options` (`key = 'creative'`) | `options.id` (contoh: `creative:1`) | Memetakan `contents.production_status`. Label UI: `Status Produksi`. |
| Divisi | `divisions` | `divisions.id` (integer) | Bisa kosong (`[]`) jika master divisi belum diisi. |
| PIC Produksi | `accounts` | `accounts.id` (integer) | Langsung merujuk ke `accounts.id`. Akun nonaktif berhistori `contents.pic_account_id` tetap disertakan. |

## `GET /api/creative-desk/dashboard/filters`

Mengembalikan seluruh opsi master untuk filter global Dashboard beserta periode default bulan berjalan dalam timezone `Asia/Jakarta`.

### Aturan Data Master

- `apps`: diambil dari `options` dengan `key = 'app'` dan `archived = false`, diurutkan berdasarkan `sort`, lalu `id`. Tidak membaca tabel `platforms`.
- `types`: daftar tetap `["Video", "Carousel", "Singlepost"]`.
- `statuses`: diambil dari `options` dengan `key = 'creative'` dan `archived = false`, diurutkan berdasarkan `sort`, lalu `id`. Field `status_label` berisi `"Status Produksi"` sebagai label UI untuk `contents.production_status`. Kolom workflow lain (`script`, `talent`, `qc`, `priority`) tidak masuk kontrak filter ini.
- `divisions`: diambil dari `divisions` urut `id`. Jika tabel kosong, respons tetap **200 OK** dengan `"divisions": []`.
- `pics`: diambil dari `accounts` (`accounts.is_active = true` atau akun nonaktif yang pernah tercatat di `contents.pic_account_id`), diurutkan berdasarkan `fullname`, lalu `id`. Tidak memfilter berdasarkan role. Field `division_id` dan `division` bernilai `null` jika akun tidak terikat divisi.
- `defaults`: periode default bulan berjalan (tanggal 1 pukul `00:00:00` hingga hari terakhir bulan berjalan pukul `23:59:59`, `Asia/Jakarta`).
- Opsi arsip (`options.archived = true`): tidak ditampilkan pada daftar master default `apps` dan `statuses`, tetapi ID opsi valid dengan `key` yang sesuai tetap diterima saat validasi parameter filter agar data historis tetap bisa disaring.

### Contoh Request

```http
GET /api/creative-desk/dashboard/filters HTTP/1.1
Accept: application/json
```

### Contoh Response 200 OK

```json
{
    "data": {
        "apps": [
            {
                "id": "app:1",
                "label": "JadiASN",
                "category": "JadiASN",
                "sort": 0,
                "archived": false
            },
            {
                "id": "app:8",
                "label": "Cerebrum",
                "category": "Cerebrum",
                "sort": 7,
                "archived": false
            }
        ],
        "types": ["Video", "Carousel", "Singlepost"],
        "statuses": [
            {
                "id": "creative:1",
                "label": "Belum diedit",
                "semantic": "Belum",
                "sort": 0,
                "archived": false
            },
            {
                "id": "creative:2",
                "label": "Done",
                "semantic": "Done",
                "sort": 1,
                "archived": false
            }
        ],
        "status_label": "Status Produksi",
        "divisions": [
            {
                "id": 1,
                "code_division": "CRT",
                "name": "Creative"
            },
            {
                "id": 2,
                "code_division": "MKT",
                "name": "Marketing"
            }
        ],
        "pics": [
            {
                "id": 2,
                "fullname": "Dimas Creative",
                "username": "dimas.crt",
                "is_active": true,
                "division_id": 1,
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                }
            },
            {
                "id": 5,
                "fullname": "Raka Mantan PIC",
                "username": "raka.old",
                "is_active": false,
                "division_id": null,
                "division": null
            }
        ],
        "defaults": {
            "mode": "current_month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00"
        }
    }
}
```

### Contoh Response 200 OK (Master Divisi Kosong)

```json
{
    "data": {
        "apps": [],
        "types": ["Video", "Carousel", "Singlepost"],
        "statuses": [],
        "status_label": "Status Produksi",
        "divisions": [],
        "pics": [
            {
                "id": 1,
                "fullname": "Admin",
                "username": "admin",
                "is_active": true,
                "division_id": null,
                "division": null
            }
        ],
        "defaults": {
            "mode": "current_month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00"
        }
    }
}
```

## `GET /api/creative-desk/dashboard/kpi`

Menyediakan agregasi KPI Summary dan Target Achievement dengan memproses target kalender (`calendar`), pembagian target per divisi (`divisions`), dan target KPI individu per staff (`individual`) secara terpisah. Sumber target tidak pernah dijumlahkan ulang dan tidak pernah digabung dalam satu `JOIN`. Pencatatan target bersama, pembagian divisi, dan target individu tersedia pada [creative-desk-targets.md](creative-desk-targets.md).

### Sumber Data, Grain, dan Tanggal Acuan

| Bagian | Target | Grain | Tanggal Periode Target | Realisasi | Tanggal Acuan Realisasi |
|---|---|---|---|---|---|
| `calendar` | `SUM(calendar_plans.amount)` | `(app, type, date)` | `calendar_plans.date` | Konten unik (`COUNT(DISTINCT contents.id)`) dengan `production_status` merujuk opsi `options(key = 'creative', semantic = 'Posted')` (termasuk konten arsip; maksimal 1 kredit per konten) | `contents.upload_date` (bulan deadline) |
| `divisions` | `SUM(calendar_plan_divisions.amount)` per divisi (`Creative`/`Marketing`) | `(app, type, date, division_id)` | `calendar_plan_divisions.date` | Konten `Posted` unik (`COUNT(DISTINCT contents.id)`) dengan `contents.pic_division_id = division_id` (termasuk konten arsip) | `contents.upload_date` (bulan deadline) |
| `individual` (`kpi_type = 'marketing'`) | `SUM(kpis.amount)` per `(kpis.user_id, kpis.kpi_type)` | `(user_id, kpi_type, app, type, work_date)` | `kpis.work_date` | Konten `Posted` unik dengan `contents.pic_account_id = staff` dan `contents.pic_division_id` termasuk divisi Marketing (`code_division = 'MKT'`) | `contents.upload_date` (bulan deadline) |
| `individual` (`kpi_type = 'creative'`) | `SUM(kpis.amount)` per `(kpis.user_id, kpis.kpi_type)` | `(user_id, kpi_type, app, type, work_date)` | `kpis.work_date` | Konten `Posted` unik dengan `contents.pic_account_id = staff` dan `contents.pic_division_id` termasuk divisi Creative (`code_division = 'CRT'`) | `contents.upload_date` (bulan deadline) |

- **Aturan kredit KPI dari PIC konten & penguncian saat `Posted` (`SAV-55` review):**
  - Kredit KPI hanya diberikan saat Status Produksi (`contents.production_status`) saat ini berada pada status `Posted` (`options.semantic = 'Posted'`). Status `Ready` belum memberikan kredit KPI.
  - Periode realisasi dihitung berdasarkan bulan deadline (`contents.upload_date`). Konten `Posted` tanpa `upload_date` (`upload_date IS NULL`) tidak masuk ke periode mana pun. Jika `upload_date` dipindahkan ke bulan lain lewat `PATCH /deadline`, realisasi otomatis berpindah ke bulan deadline terbaru.
  - Sumber kredit berasal langsung dari `contents.pic_account_id` dan `contents.pic_division_id` milik konten yang statusnya saat ini `Posted` (maksimal satu kredit per konten). Target bersama (`calendar`) menghitung konten `Posted` unik secara langsung (`COUNT(DISTINCT contents.id)`), tanpa menjumlahkan ulang kredit individu, dan tetap menghitung konten `Posted` yang tidak memiliki PIC (`pic_account_id = NULL`) pada bagian `calendar`.
  - Konten yang sudah `Posted` tetap dihitung pada realisasi KPI meskipun kemudian diarsipkan (`contents.archived = true`).
  - Selama berstatus `Posted`, `contents.pic_account_id` dan `contents.pic_division_id` dikunci di backend (`422` pada perubahan PIC, `200` no-op bila nilai identik); koreksi `published_date` saat sudah `Posted` juga tidak mengubah PIC maupun kredit.
  - Apabila status mundur dari `Posted` (misalnya ke `Revision`), realisasi langsung berkurang dari periode tersebut dan kunci PIC terbuka kembali. Jika PIC diganti saat `Revision` lalu konten kembali menjadi `Posted`, kredit mengikuti PIC dan divisi PIC terbaru pada konten (tetap 1 kredit per konten, tidak ganda).
  - **Alasan menggunakan kolom PIC pada `contents` (bukan tabel `kpis` atau kolom snapshot terpisah):** tabel `kpis` tetap khusus menyimpan target KPI individu dan memiliki unique constraint `(user_id, kpi_type, app, type, work_date)` sehingga tidak dapat menyimpan atribusi per konten, sedangkan penguncian PIC selama `Posted` memastikan `contents.pic_account_id` dan `contents.pic_division_id` sudah konsisten sebagai sumber tunggal kredit tanpa kolom snapshot kredit terpisah.
- **Jenis KPI dari divisi PIC konten (`contents.pic_division_id`):** realisasi individu menentukan `kpi_type` dari pilihan divisi pada konten (`CreativeDeskDashboardFilter::isMarketingDivision()` -> `'marketing'`, `CreativeDeskDashboardFilter::isCreativeDivision()` -> `'creative'`, hanya membaca `code_division` `'MKT'`/`'CRT'` tanpa fallback nama tampilan), bukan dari divisi aktif akun saat laporan dibuka. Jika PIC berpindah divisi pada tabel `accounts` setelah konten `Posted`, realisasi historis tetap mengikuti `contents.pic_division_id`. Apabila `pic_division_id = NULL`, konten tidak memberi kredit individu namun tetap terhitung di target bersama (`calendar`). Kolom `accounts.division_id` pada baris target `kpis` tidak diubah.
- **Satu staff dengan dua jenis target dalam periode yang sama:** apabila satu staff memiliki target atau realisasi `marketing` dan `creative` pada periode yang sama, keduanya dikembalikan sebagai dua baris terpisah pada `individual` (berurutan `marketing` lalu `creative`).
- Realisasi individu dihitung per pasangan `(staff, kpi_type)` sepanjang periode filter berdasarkan `contents.upload_date` (tidak dicocokkan per hari terhadap `kpis.work_date`). `kpis.work_date` adalah tanggal slot target, sehingga target dan realisasi berada pada periode yang sama: target November dibandingkan dengan konten ber-deadline November, meskipun baru `Posted` pada Desember.
- Jika ada baris `kpis` dengan nilai `kpi_type` di luar `marketing` dan `creative`, baris tetap ditampilkan dengan nilai `target` apa adanya dan `realization: null`, `achievement: null`, `difference: null`, `remaining: null`.
- Daftar `individual` merupakan gabungan pasangan `(account_id, kpi_type)` dari `kpis` pada periode terpilih dan realisasi pada `contents` (`pic_account_id` + `kpi_type` dari `pic_division_id`) agar kasus realisasi ada tanpa target tetap terlihat (`target: null`, `target_status: "unavailable"`), diurutkan berdasarkan `fullname`, `id`, lalu `kpi_type` (`marketing`, `creative`).
- Konten `Posted` dengan `contents.archived = true` tetap dihitung pada realisasi KPI, dan akun nonaktif (`accounts.is_active = false`) tetap dihitung.

### Formula dan Aturan `NULL` vs `0`

Seluruh formula dihitung di backend:

- `achievement`: `(realization / target) * 100`, dibulatkan 2 desimal. Bernilai `null` jika `target` bernilai `0`, `target` tidak tersedia (`null`), atau `realization` bernilai `null` (FE menampilkan `null` sebagai `N/A`, tanpa pembagian dengan nol).
- `difference`: `realization - target`. Bernilai `null` jika `target` atau `realization` bernilai `null`.
- `remaining`: `max(target - realization, 0)`. Bernilai `null` jika `target` atau `realization` bernilai `null`.

Pembedaan kondisi target dan realisasi:

- `target_status`:
  - `available`: `target > 0`.
  - `zero`: ada baris target non-NULL dengan jumlah `0`.
  - `unavailable`: tidak ada baris target pada periode/filter, atau seluruh `calendar_plans.amount` bernilai `NULL`.
- `calendar_plans.amount = NULL` bukan angka `0`. `SUM` mengabaikan baris `NULL`; jika tidak ada baris sama sekali atau seluruh baris bernilai `NULL`, `target` dikembalikan sebagai `null` dan `target_status` sebagai `"unavailable"`.
- **Realisasi `0` vs realisasi belum tersedia (`null`):**
  - Pada `calendar` dan `divisions`: jika opsi Status Produksi `Posted` (`options(key = 'creative', semantic = 'Posted')`) tersedia dan tidak ada konten yang memenuhi syarat, `realization` bernilai `0` (dengan `achievement`, `difference`, dan `remaining` dihitung normal terhadap `target`; apabila realisasi melebihi target, `achievement > 100`, `difference > 0`, dan `remaining = 0`). Jika opsi `Posted` tidak ditemukan di master `options`, sistem belum dapat menghitung realisasi sehingga `target` tetap dikembalikan sementara `realization`, `achievement`, `difference`, dan `remaining` bernilai `null`.
  - Pada `divisions`: dikembalikan untuk setiap divisi Creative/Marketing (diurutkan `divisions.id ASC`). Jika tidak ada baris `calendar_plan_divisions` yang cocok pada periode/filter, `target` bernilai `null` dan `target_status = "unavailable"`.
  - Pada `individual`: `realization` bernilai integer `>= 0` untuk `kpi_type` `marketing` dan `creative`, atau `null` jika `kpi_type` tidak dikenali.

### Cakupan Filter per Bagian dan Anti-Duplikasi

| Filter | `calendar` (target & realisasi) | `divisions` (target & realisasi) | `individual` target (`kpis`) | `individual` realisasi (`contents`) |
|---|---|---|---|---|
| Periode (`month` / `date_from`+`date_to`) | Ya (`calendar_plans.date` / `contents.upload_date`) | Ya (`calendar_plan_divisions.date` / `contents.upload_date`) | Ya (`kpis.work_date`) | Ya (`contents.upload_date`) |
| `apps[]` | Ya | Ya | Ya | Ya |
| `types[]` | Ya | Ya | Ya | Ya |
| `statuses[]` | Diabaikan | Diabaikan | Diabaikan | Diabaikan |
| `pic_ids[]` | Diabaikan | Diabaikan | Ya (`kpis.user_id`) | Ya (`contents.pic_account_id`) |
| `division_ids[]` | Diabaikan | Ya (`division_id` & `pic_division_id`) | Ya (`accounts.division_id`) | Ya (`contents.pic_division_id`) |

- `statuses[]` (Status Produksi) tidak dapat diterapkan pada tabel target (`calendar_plans`, `calendar_plan_divisions`, dan `kpis`), sehingga diabaikan pula pada realisasi agar nilai achievement tidak terdistorsi (realisasi selalu hanya menghitung konten `Posted`).
- `pic_ids[]` dan `division_ids[]` diabaikan pada `calendar` karena grain `calendar_plans` tidak memiliki dimensi staff maupun divisi. Pada `divisions`, `division_ids[]` menyaring daftar divisi Creative/Marketing yang dikembalikan (beserta `calendar_plan_divisions.division_id` dan `contents.pic_division_id`), sedangkan `pic_ids[]` diabaikan karena ringkasan berada pada level divisi. Pada realisasi `individual`, `pic_ids[]` menyaring `contents.pic_account_id` dan `division_ids[]` menyaring `contents.pic_division_id`.
- Blok `filter` pada response tetap mengembalikan seluruh parameter filter yang dikirim apa adanya.
- Anti-duplikasi: `calendar_plans`, `calendar_plan_divisions`, `kpis`, realisasi kalender, realisasi per divisi, dan realisasi individu (`pic_account_id`, `pic_division_id`) diagregasi lewat query terpisah tanpa saling `JOIN` dan tanpa `JOIN` ke `events`. Banyak baris `kpis` maupun `calendar_plan_divisions` pada satu slot `(app, type, date)` tidak pernah menggandakan target `calendar_plans`.

### Contoh Request

```http
GET /api/creative-desk/dashboard/kpi?month=2026-12 HTTP/1.1
Accept: application/json
```

### Contoh Response 200 OK (Normal)

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "calendar": {
            "target": 30,
            "target_status": "available",
            "realization": 24,
            "achievement": 80,
            "difference": -6,
            "remaining": 6
        },
        "divisions": [
            {
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "target": 20,
                "target_status": "available",
                "realization": 18,
                "achievement": 90,
                "difference": -2,
                "remaining": 2
            },
            {
                "division": {
                    "id": 2,
                    "code_division": "MKT",
                    "name": "Marketing"
                },
                "target": 10,
                "target_status": "available",
                "realization": 6,
                "achievement": 60,
                "difference": -4,
                "remaining": 4
            }
        ],
        "individual": [
            {
                "account_id": 2,
                "fullname": "Dimas Creative",
                "username": "dimas.crt",
                "is_active": true,
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "kpi_type": "creative",
                "target": 20,
                "target_status": "available",
                "realization": 18,
                "achievement": 90,
                "difference": -2,
                "remaining": 2
            }
        ]
    }
}
```

### Contoh Response 200 OK (Data Kosong)

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-08",
            "date_from": "2026-08-01",
            "date_to": "2026-08-31",
            "start_at": "2026-08-01T00:00:00+07:00",
            "end_at": "2026-08-31T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "calendar": {
            "target": null,
            "target_status": "unavailable",
            "realization": 0,
            "achievement": null,
            "difference": null,
            "remaining": null
        },
        "divisions": [
            {
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "target": null,
                "target_status": "unavailable",
                "realization": 0,
                "achievement": null,
                "difference": null,
                "remaining": null
            },
            {
                "division": {
                    "id": 2,
                    "code_division": "MKT",
                    "name": "Marketing"
                },
                "target": null,
                "target_status": "unavailable",
                "realization": 0,
                "achievement": null,
                "difference": null,
                "remaining": null
            }
        ],
        "individual": []
    }
}
```

### Contoh Response 200 OK (Target 0)

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00",
            "apps": ["app:1"],
            "types": ["Video"],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "calendar": {
            "target": 0,
            "target_status": "zero",
            "realization": 3,
            "achievement": null,
            "difference": 3,
            "remaining": 0
        },
        "divisions": [
            {
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "target": 0,
                "target_status": "zero",
                "realization": 2,
                "achievement": null,
                "difference": 2,
                "remaining": 0
            },
            {
                "division": {
                    "id": 2,
                    "code_division": "MKT",
                    "name": "Marketing"
                },
                "target": null,
                "target_status": "unavailable",
                "realization": 1,
                "achievement": null,
                "difference": null,
                "remaining": null
            }
        ],
        "individual": [
            {
                "account_id": 2,
                "fullname": "Dimas Creative",
                "username": "dimas.crt",
                "is_active": true,
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "kpi_type": "creative",
                "target": 0,
                "target_status": "zero",
                "realization": 2,
                "achievement": null,
                "difference": 2,
                "remaining": 0
            }
        ]
    }
}
```

### Error

- `401 Unauthenticated`: request tanpa sesi login (mengikuti bagian Respons Error di bawah).
- `422 Unprocessable Entity`: parameter periode atau filter invalid (mengikuti seluruh aturan validasi `CreativeDeskDashboardFilterRequest` pada bagian Respons Error).

## `GET /api/creative-desk/dashboard/deadlines`

Mengklasifikasikan dan menghitung konten aktif berdasarkan deadline (`contents.upload_date`) ke dalam tiga kategori prioritas: `Upcoming`, `Due Today`, dan `Overdue`. Endpoint ini bersifat read-only dan tidak mengubah deadline maupun status produksi konten.

### Aturan Klasifikasi (Aturan Final)

- **Field sumber deadline:** `contents.upload_date` (nilai terbaru yang tersimpan di database; perubahan deadline dan histori menjadi tanggung jawab `SAV-13`).
- **Definisi `today` dan timezone:** tanggal hari ini menurut `Asia/Jakarta` (WIB). Pergantian hari terjadi pada pukul `00:00:00+07:00`.
- **Kondisi selesai (D1):** konten dianggap selesai dan keluar dari antrean deadline jika `contents.production_status` merujuk opsi `Posted` (`options.key = 'creative'`, `options.semantic = 'Posted'`). Kolom `contents.published_date` tidak dipakai untuk menentukan status selesai; konten non-`Posted` (misalnya `Posted -> Revision`) yang masih menyimpan `published_date` tetap dihitung pada kategori deadline sesuai `upload_date`-nya.
- **Batas kategori dan batas Upcoming (D2):** tiga kategori saling eksklusif sehingga satu konten dihitung paling banyak satu kali:

| `key` | `label` | Kondisi `contents.upload_date` |
|---|---|---|
| `upcoming` | `Upcoming` | `today + 1` sampai `today + 3` (`UPCOMING_DAYS = 3`) |
| `due_today` | `Due Today` | `upload_date = today` |
| `overdue` | `Overdue` | `upload_date < today` |

- Deadline di atas `today + 3` tidak masuk ke ketiga kategori tersebut.
- **Aturan prioritas Trend/Urgent (D3):** konten berprioritas `Trend` (`priority:2`) dan `Urgent` (`priority:3`) tidak dikecualikan dari ketiga kategori monitoring deadline ini. Pengecualian Trend/Urgent hanya berlaku untuk keterlambatan per tahap (skrip H-3, edit H-1) di luar scope endpoint ini; konten Trend/Urgent yang melewati `upload_date` dan belum Posted tetap masuk `Overdue`.
- **Tanggal acuan filter periode (D4 & `SAV-56`):**
  - Untuk `Upcoming` dan `Due Today`, filter periode (`current_month`, `month`, atau `date_range`) diterapkan pada `contents.upload_date`. Jumlah tiap kategori adalah irisan antara rentang kategori dan periode filter aktif (`deadline_from` dan `deadline_to` bernilai `null` jika irisan kosong).
  - Untuk `Overdue`, perhitungan **tidak dibatasi oleh filter periode** agar tunggakan belum selesai dari periode sebelumnya (misalnya deadline November saat Dashboard membuka Desember) tetap terlihat. `Overdue` menghitung seluruh konten dengan status bukan `Posted` (`options.key = 'creative'`, `options.semantic <> 'Posted'`) dan tidak diarsipkan (`archived = false`) dengan `contents.upload_date < today` (meskipun `published_date` terisi karena pernah `Posted`).
  - Contoh: saat hari ini `2026-12-01` dengan filter default `month=2026-12`, konten ber-deadline November 2026 yang belum Posted dan tidak diarsipkan tetap masuk `overdue` (`deadline_from: null`, `deadline_to: "2026-11-30"`). Jika filter diubah ke `month=2026-11`, `upcoming` dan `due_today` bernilai `0` (`deadline_from: null`, `deadline_to: null`), sedangkan `overdue` tetap menghitung seluruh tunggakan sebelum `2026-12-01`.
- **Deadline kosong:** konten dengan `contents.upload_date IS NULL` tidak masuk kategori mana pun.
- **Konten arsip dan akun nonaktif:** konten dengan `contents.archived = true` dikecualikan; konten milik PIC Produksi nonaktif (`accounts.is_active = false`) tetap dihitung.
- **Filter yang berlaku:** seluruh filter dimensi (`apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) tetap berlaku pada ketiga kategori (`Upcoming`, `Due Today`, dan `Overdue`) melalui `contentsQuery`. Filter periode (`month`, `date_from`/`date_to`) hanya membatasi `Upcoming` dan `Due Today`.
- **Konteks drilldown (`SAV-9`):** setiap kategori selalu dikembalikan dengan urutan `upcoming`, `due_today`, `overdue` beserta `deadline_from`, `deadline_to`, dan blok `filter`. Untuk `upcoming` dan `due_today`, `deadline_from`/`deadline_to` adalah rentang `upload_date` efektif hasil irisan kategori dan periode (`null` jika irisan kosong). Untuk `overdue`, `deadline_from` selalu `null` (batas bawah terbuka ke periode sebelumnya) dan `deadline_to` selalu `today - 1`; FE (`SAV-24`/`SAV-25`/`SAV-33`) jangan menganggap `deadline_from: null` pada `overdue` sebagai irisan kosong selama `deadline_to` terisi.

### Contoh Request

```http
GET /api/creative-desk/dashboard/deadlines HTTP/1.1
Accept: application/json
```

### Contoh Response 200 OK (Normal, `today = 2026-12-01`, Default Bulan Berjalan)

Pada contoh ini `overdue` tetap menghitung tunggakan belum Posted dari periode sebelumnya dengan `deadline_from: null` dan `deadline_to: "2026-11-30"` meskipun periode aktif dimulai pada `2026-12-01`:

```json
{
    "data": {
        "filter": {
            "mode": "current_month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "today": "2026-12-01",
        "timezone": "Asia/Jakarta",
        "upcoming_days": 3,
        "categories": [
            {
                "key": "upcoming",
                "label": "Upcoming",
                "count": 5,
                "deadline_from": "2026-12-02",
                "deadline_to": "2026-12-04"
            },
            {
                "key": "due_today",
                "label": "Due Today",
                "count": 2,
                "deadline_from": "2026-12-01",
                "deadline_to": "2026-12-01"
            },
            {
                "key": "overdue",
                "label": "Overdue",
                "count": 3,
                "deadline_from": null,
                "deadline_to": "2026-11-30"
            }
        ]
    }
}
```

### Contoh Response 200 OK (Filter Bulan Lalu, `month=2026-11`, `today = 2026-12-01`)

`upcoming` dan `due_today` bernilai `0` karena berada di luar `2026-11`, sedangkan `overdue` tetap menghitung seluruh tunggakan sebelum `2026-12-01` tanpa batas awal periode:

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-11",
            "date_from": "2026-11-01",
            "date_to": "2026-11-30",
            "start_at": "2026-11-01T00:00:00+07:00",
            "end_at": "2026-11-30T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "today": "2026-12-01",
        "timezone": "Asia/Jakarta",
        "upcoming_days": 3,
        "categories": [
            {
                "key": "upcoming",
                "label": "Upcoming",
                "count": 0,
                "deadline_from": null,
                "deadline_to": null
            },
            {
                "key": "due_today",
                "label": "Due Today",
                "count": 0,
                "deadline_from": null,
                "deadline_to": null
            },
            {
                "key": "overdue",
                "label": "Overdue",
                "count": 4,
                "deadline_from": null,
                "deadline_to": "2026-11-30"
            }
        ]
    }
}
```

### Contoh Response 200 OK (Data Kosong)

Saat tidak ada konten yang memenuhi filter, endpoint tetap mengembalikan **200 OK** dengan ketiga kategori bernilai `count: 0`:

```json
{
    "data": {
        "filter": {
            "mode": "date_range",
            "timezone": "Asia/Jakarta",
            "month": null,
            "date_from": "2026-12-01",
            "date_to": "2026-12-10",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-10T23:59:59+07:00",
            "apps": ["app:1"],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "today": "2026-12-01",
        "timezone": "Asia/Jakarta",
        "upcoming_days": 3,
        "categories": [
            {
                "key": "upcoming",
                "label": "Upcoming",
                "count": 0,
                "deadline_from": "2026-12-02",
                "deadline_to": "2026-12-04"
            },
            {
                "key": "due_today",
                "label": "Due Today",
                "count": 0,
                "deadline_from": "2026-12-01",
                "deadline_to": "2026-12-01"
            },
            {
                "key": "overdue",
                "label": "Overdue",
                "count": 0,
                "deadline_from": null,
                "deadline_to": "2026-11-30"
            }
        ]
    }
}
```

### Error

- `401 Unauthenticated`: request tanpa sesi login (mengikuti bagian Respons Error di bawah).
- `422 Unprocessable Entity`: parameter periode atau filter invalid (mengikuti seluruh aturan validasi `CreativeDeskDashboardFilterRequest` pada bagian Respons Error).

## `GET /api/creative-desk/dashboard/production-queue`

Mengelompokkan dan menghitung konten aktif di antrean produksi ke dalam lima tahapan workflow (`Script`, `Editing`, `QC`, `Revision`, dan `Ready`) berdasarkan `production_status` yang dibaca melalui `options.semantic` (status `Posted` dikecualikan dari antrean). Endpoint ini bersifat read-only dan tidak mengubah data workflow konten.

### Penyesuaian workflow produksi (#198)

Antrean membaca `options.semantic` dari `contents.production_status` dengan pemetaan: `Script` -> `script`, `Execution` dan `Editing` -> `editing`, `QC` -> `qc`, `Revision` -> `revision`, serta `Ready` -> `upload`. Lima key kelompok tetap kompatibel dengan panel #207, dengan label `Script`, `Editing`, `QC`, `Revision`, dan `Ready`. `criteria.creative_semantic` hanya berisi nilai semantic baru per kelompok, dan ID opsi tidak di-hardcode.

`Posted` tidak masuk `total`, `mapped_total`, maupun `unmapped_count` (dideteksi melalui status pada `CreativeDeskDashboardRepository::applyNotPostedStatus()`, bukan `published_date`). Konten yang kembali dari `Posted` (misalnya ke `Revision`) masuk antrean lagi walaupun `published_date` masih tersimpan. Pengecualian arsip dan filter periode tetap berlaku, dan semantic tidak dikenal dihitung sebagai `unmapped`.

Status lama (`Skrip`, `Syuting`, `Revisi`, `Upload`, `Tayang`) tidak lagi didukung karena migrasi `2026_12_03_100000` mengganti master `creative:1..7` menjadi `Script`..`Posted` dengan ID yang sama.

### Aturan Pengelompokan dan Cakupan Antrean

- **Tanggal acuan periode (`date_basis: "upload_date"`, `date_basis_fallback: "created_date"`):** periode difilter berdasarkan `contents.upload_date` di dalam rentang periode (dasar periode yang sama dengan `Upcoming` dan `Due Today` pada endpoint `deadlines`). Apabila `contents.upload_date IS NULL`, periode memakai `contents.created_date` di dalam rentang periode agar konten tanpa deadline tetap muncul di kelompok `Script`. Contoh untuk filter `month=2026-12`:
  - konten yang dibuat `2026-11-25` dengan deadline `2026-12-03` masuk antrean `month=2026-12`;
  - konten tanpa deadline (`upload_date = NULL`) yang dibuat `2026-12-02` juga masuk antrean `month=2026-12`.
- **Publikasi dan kondisi keluar antrean:** hanya status `Posted` (`contents.production_status` merujuk `options.key = 'creative'`, `options.semantic = 'Posted'`) yang mengeluarkan konten dari antrean produksi. Kolom `published_date`, `published_url`, dan `published_by` tidak dipakai untuk mengeluarkan konten non-`Posted` dari antrean. Konten arsip (`contents.archived = true`) juga dikecualikan.
- **Akun nonaktif:** setiap konten wajib memiliki PIC Produksi (`contents.pic_account_id` `NOT NULL`); konten milik akun nonaktif (`accounts.is_active = false`) tetap dihitung.
- **Lima kelompok saling eksklusif** (setiap konten unik dihitung maksimal satu kali menggunakan `COUNT(DISTINCT contents.id)` tanpa join ke `events`):

| `key` | `label` | `options.semantic` (`creative`) |
|---|---|---|
| `script` | `Script` | `Script` |
| `editing` | `Editing` | `Execution`, `Editing` |
| `qc` | `QC` | `QC` |
| `revision` | `Revision` | `Revision` |
| `upload` | `Ready` | `Ready` |

- **Status tidak dikenal (`unmapped_count`):**
  - Konten yang merujuk `semantic` `creative` di luar tabel lima kelompok di atas maupun selain `Posted` tidak dipaksa masuk kelompok lain; jumlahnya dihitung terpisah pada `unmapped_count` sehingga `total = mapped_total + unmapped_count` tetap akurat.
- **Persentase:** tidak dikembalikan sebelum dasar penyebut persentase ditetapkan (`SAV-7` AC C.3). Response menyediakan `count` per kelompok, `mapped_total`, `unmapped_count`, dan `total`.
- **Filter yang berlaku:** seluruh parameter kontrak filter bersama (`month`, `date_from`/`date_to`, `apps[]`, `types[]`, `statuses[]`, `division_ids[]`, `pic_ids[]`) diterapkan melalui `contentsQuery` dengan predicate periode `upload_date` + fallback `created_date`.
- **Konteks drilldown (`SAV-9` / `SAV-32`):** setiap kelompok menyertakan `key`, `label`, `count`, dan `criteria` (dengan `criteria.creative_semantic` selalu bertipe array string), disertai `date_basis`, `date_basis_fallback`, dan blok `filter` di tingkat atas.
- **Catatan untuk FE (`SAV-27` / `SAV-28`):** `unmapped_count` wajib ditampilkan di antarmuka (misalnya label "Tidak terpetakan: N") supaya jumlah kelima kelompok ditambah `unmapped_count` selalu sama dengan `total`.

### Nilai Status Workflow

Nilai default seeder (`CreativeDeskOptionSeeder`) untuk key status workflow pada tabel `options`:

| Key | Label Default Seeder | `semantic` | Arti Singkat |
|---|---|---|---|
| `talent` | `Menunggu` | `Menunggu` | Pengambilan gambar talent belum dijadwalkan |
| `talent` | `Dijadwalkan` | `Dijadwalkan` | Jadwal pengambilan gambar talent sudah ditetapkan |
| `talent` | `Berjalan` | `Berjalan` | Pengambilan gambar talent sedang berlangsung |
| `talent` | `Selesai` | `Selesai` | Pengambilan gambar talent sudah selesai |
| `talent` | `Tidak Diperlukan` | `Tidak Diperlukan` | Konten tidak memerlukan pengambilan gambar talent |
| `creative` | `Script` | `Script` | Konten berada pada tahap skrip |
| `creative` | `Execution` | `Execution` | Konten berada pada tahap pengambilan gambar |
| `creative` | `Editing` | `Editing` | Konten berada pada tahap editing |
| `creative` | `QC` | `QC` | Konten berada pada tahap pemeriksaan QC |
| `creative` | `Revision` | `Revision` | Konten memerlukan perbaikan revisi |
| `creative` | `Ready` | `Ready` | Konten selesai diproduksi dan siap dipublikasikan |
| `creative` | `Posted` | `Posted` | Konten sudah dipublikasikan (dikecualikan dari antrean produksi) |

- Pengelompokan antrean memakai `options.semantic` untuk `key = 'creative'`, bukan label atau ID opsi.
- Aturan perpindahan status ditetapkan oleh Create Konten (`SAV-12` / `SAV-55`). Endpoint ini hanya membaca status yang tersimpan.
- `talent_status` tidak dibaca oleh endpoint ini. Konten Video yang berstatus `Execution` atau `Editing` tetap masuk kelompok `Editing` (`key = 'editing'`).

### Contoh Request

```http
GET /api/creative-desk/dashboard/production-queue?month=2026-12 HTTP/1.1
Accept: application/json
```

### Contoh Response 200 OK (Normal)

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-12",
            "date_from": "2026-12-01",
            "date_to": "2026-12-31",
            "start_at": "2026-12-01T00:00:00+07:00",
            "end_at": "2026-12-31T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "date_basis": "upload_date",
        "date_basis_fallback": "created_date",
        "total": 12,
        "mapped_total": 11,
        "unmapped_count": 1,
        "groups": [
            {
                "key": "script",
                "label": "Script",
                "count": 3,
                "criteria": { "creative_semantic": ["Script"] }
            },
            {
                "key": "editing",
                "label": "Editing",
                "count": 4,
                "criteria": { "creative_semantic": ["Execution", "Editing"] }
            },
            {
                "key": "qc",
                "label": "QC",
                "count": 2,
                "criteria": { "creative_semantic": ["QC"] }
            },
            {
                "key": "revision",
                "label": "Revision",
                "count": 1,
                "criteria": { "creative_semantic": ["Revision"] }
            },
            {
                "key": "upload",
                "label": "Ready",
                "count": 1,
                "criteria": { "creative_semantic": ["Ready"] }
            }
        ]
    }
}
```

### Contoh Response 200 OK (Data Kosong)

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-08",
            "date_from": "2026-08-01",
            "date_to": "2026-08-31",
            "start_at": "2026-08-01T00:00:00+07:00",
            "end_at": "2026-08-31T23:59:59+07:00",
            "apps": [],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "date_basis": "upload_date",
        "date_basis_fallback": "created_date",
        "total": 0,
        "mapped_total": 0,
        "unmapped_count": 0,
        "groups": [
            { "key": "script", "label": "Script", "count": 0, "criteria": { "creative_semantic": ["Script"] } },
            { "key": "editing", "label": "Editing", "count": 0, "criteria": { "creative_semantic": ["Execution", "Editing"] } },
            { "key": "qc", "label": "QC", "count": 0, "criteria": { "creative_semantic": ["QC"] } },
            { "key": "revision", "label": "Revision", "count": 0, "criteria": { "creative_semantic": ["Revision"] } },
            { "key": "upload", "label": "Ready", "count": 0, "criteria": { "creative_semantic": ["Ready"] } }
        ]
    }
}
```

### Error

- `401 Unauthenticated`: request tanpa sesi login (mengikuti bagian Respons Error di bawah).
- `422 Unprocessable Entity`: parameter periode atau filter invalid (mengikuti seluruh aturan validasi `CreativeDeskDashboardFilterRequest` pada bagian Respons Error).

## `GET /api/creative-desk/dashboard/pic-contributions`

Kontribusi PIC Produksi per akun dan divisi kredit (`SAV-8` / `SAV-29`). Dua metrik dihitung terpisah dan tidak pernah digabung. Endpoint read-only dan tidak mengubah assignment.

### Definisi Metrik

| Metrik | Sumber | Tanggal acuan | Atribusi | Keunikan |
|---|---|---|---|---|
| `assigned_count` (Jumlah Penugasan) | `events` dengan `field = 'pic_account_id'`, dari `PATCH /api/creative-desk/contents/{content}/pic` | `events.at` dalam periode (WIB) | Akun pada `events.to_value` saat event terjadi. Reassign berikutnya tidak memindahkan penugasan lama. | Konten unik per PIC per divisi dalam periode. Assign ulang konten yang sama ke PIC yang sama dihitung satu kali. |
| `completed_count` (Jumlah Editing Selesai) | `contents` berstatus `Posted` (`options.semantic`) | `contents.upload_date` dalam periode | `contents.pic_account_id` (PIC terkunci selama `Posted`, aturan #198) | Satu kredit per konten. |

- **Divisi kredit** kedua metrik memakai `contents.pic_division_id` (pilihan divisi pada konten), bukan `accounts.division_id`. Akun yang pindah divisi tetap tercatat pada divisi kontennya. Satu PIC bisa muncul di lebih dari satu baris `items` bila kontennya berada di divisi berbeda.
- **Keterbatasan divisi penugasan:** `events` tidak menyimpan divisi saat assignment, jadi `assigned_count` memakai `contents.pic_division_id` saat laporan dibuka. Jika konten kemudian dipindah ke PIC divisi lain, penugasan lama ikut tampil di divisi konten yang baru.
- **Filter:** `month` / `date_from` + `date_to`, `apps[]`, `types[]`, `division_ids[]` (ke `contents.pic_division_id`), dan `pic_ids[]`. Untuk `assigned_count`, `pic_ids[]` mencocokkan akun pada event (`events.to_value`), bukan PIC saat ini. `statuses[]` divalidasi tetapi tidak dipakai, sama seperti KPI. Konten arsip tetap dihitung karena pekerjaannya sudah terjadi.
- **Akun nonaktif** tetap tampil dengan `is_active: false`.
- **Drilldown ke Worksheet (`SAV-33`):** klik metrik membawa `pic_ids[]` = `items[].account_id`, `division_ids[]` = `items[].division.id`, dan `pic_metric` = `assigned` atau `completed` (pengganti `editor_metric`). `pic_metric=assigned` memakai definisi event (konten yang pernah ditugaskan ke PIC itu dalam periode), sedangkan `pic_ids[]` tanpa `pic_metric` tetap berarti PIC saat ini. Filter `division_ids[]` di Worksheet memakai `contents.pic_division_id`. Detail: [docs/creative-desk-worksheet-deeplink.md](../creative-desk-worksheet-deeplink.md).
- **Nol vs kosong:** `is_empty: true` dengan `items: []` berarti tidak ada penugasan maupun konten selesai dalam cakupan filter. Item dengan `0` berarti PIC punya salah satu metrik, tetapi metrik lainnya nol.

### `data_limitations`

| Field | Arti |
|---|---|
| `contents_without_assignment_history_count` | Konten (periode `upload_date`, fallback `created_date`, filter apps/types/PIC/divisi saat ini) yang PIC saat ini tidak punya event `pic_account_id` dengan `to_value` yang sama. Konten ini tidak masuk `assigned_count`. Contoh: data impor atau konten yang PIC-nya diisi saat dibuat tanpa event. Backend tidak merekonstruksi penugasan dari PIC saat ini. |
| `invalid_assignment_event_count` | Penugasan dalam periode (konten unik per `to_value`) dari event `pic_account_id` yang `to_value`-nya bukan ID akun valid atau akunnya tidak ditemukan. Dilaporkan, tidak dikreditkan. |

Konten `Posted` tanpa PIC tidak mungkin terjadi: `contents.pic_account_id` dan `contents.pic_division_id` `NOT NULL`, dan `PATCH /pic` tidak menerima `null`.

### Contoh Request

```http
GET /api/creative-desk/dashboard/pic-contributions?month=2026-12
Accept: application/json
```

### Contoh Response 200 OK

```json
{
  "data": {
    "filter": {
      "mode": "month",
      "timezone": "Asia/Jakarta",
      "month": "2026-12",
      "date_from": "2026-12-01",
      "date_to": "2026-12-31",
      "start_at": "2026-12-01T00:00:00+07:00",
      "end_at": "2026-12-31T23:59:59+07:00",
      "apps": [],
      "types": [],
      "statuses": [],
      "division_ids": [],
      "pic_ids": []
    },
    "is_empty": false,
    "summary": {
      "assigned_total": 4,
      "completed_total": 3
    },
    "items": [
      {
        "account_id": 2,
        "fullname": "Ayu Creative",
        "username": "ayu.crt",
        "is_active": true,
        "division": { "id": 1, "code_division": "CRT", "name": "Creative" },
        "assigned_count": 1,
        "completed_count": 2
      },
      {
        "account_id": 3,
        "fullname": "Bima Creative",
        "username": "bima.crt",
        "is_active": false,
        "division": { "id": 1, "code_division": "CRT", "name": "Creative" },
        "assigned_count": 2,
        "completed_count": 0
      },
      {
        "account_id": 4,
        "fullname": "Citra Marketing",
        "username": "citra.mkt",
        "is_active": true,
        "division": { "id": 2, "code_division": "MKT", "name": "Marketing" },
        "assigned_count": 0,
        "completed_count": 1
      }
    ],
    "data_limitations": {
      "contents_without_assignment_history_count": 2,
      "invalid_assignment_event_count": 0
    }
  }
}
```

Urutan `items`: `fullname`, lalu `id` akun, lalu `division.id`.

### Error

- `401 Unauthenticated`: request tanpa sesi login.
- `422 Unprocessable Entity`: parameter periode atau filter invalid (aturan `CreativeDeskDashboardFilterRequest`).

## Kontrak Filter Bersama

Seluruh endpoint fitur Dashboard CreativeDesk (`SAV-20`, `SAV-23`, `SAV-26`, `SAV-29`) menerima query parameter filter yang sama melalui `App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest`. Kirim parameter yang identik ke setiap endpoint Dashboard agar seluruh area menampilkan cakupan data yang selaras.

### Parameter Query

| Parameter | Format | Wajib | Keterangan |
|---|---|---|---|
| `month` | `YYYY-MM` | Tidak | Mode bulan penuh (contoh: `month=2026-11`). Tidak boleh digabung dengan `date_from`/`date_to`. |
| `date_from` | `YYYY-MM-DD` | Wajib jika `date_to` diisi | Tanggal mulai rentang inklusif (`00:00:00` WIB). |
| `date_to` | `YYYY-MM-DD` | Wajib jika `date_from` diisi | Tanggal akhir rentang inklusif (`23:59:59` WIB), tidak boleh sebelum `date_from`. |
| `apps[]` | array string (`options.id`, `key=app`) | Tidak | Multi-value, contoh `apps[]=app:1&apps[]=app:8`. Kosongkan untuk semua Apps. |
| `types[]` | array string | Tidak | Multi-value dari `Video`, `Carousel`, `Singlepost`. Kosongkan untuk semua tipe. |
| `statuses[]` | array string (`options.id`, `key=creative`) | Tidak | Multi-value Status Produksi (`contents.production_status`). Kosongkan untuk semua status. |
| `division_ids[]` | array integer (`divisions.id`) | Tidak | Multi-value ID divisi. Kosongkan untuk semua divisi. |
| `pic_ids[]` | array integer (`accounts.id`) | Tidak | Multi-value ID PIC Produksi. Kosongkan untuk semua PIC Produksi. |

Catatan pagination: kontrak filter bersama tidak memaksakan `page` atau `per_page`. Endpoint fitur yang membutuhkan daftar berhalaman (mengikuti pola `TransactionListRequest` yang memperluas `PerformanceFilterRequest`) dapat memperluas `CreativeDeskDashboardFilterRequest` dan menambahkan aturan `page` dan `per_page` sesuai kebutuhannya.

### Aturan Periode dan Timezone (`Asia/Jakarta`)

Pilih **paling banyak satu** mode periode:

| Mode (`filter.mode`) | Parameter | Rentang Waktu Efektif (`Asia/Jakarta`) |
|---|---|---|
| `current_month` (default) | Tanpa parameter periode | Hari ke-1 bulan berjalan `00:00:00+07:00` sampai hari terakhir bulan berjalan `23:59:59+07:00` |
| `month` | `month=YYYY-MM` | Hari ke-1 bulan terpilih `00:00:00+07:00` sampai hari terakhir bulan terpilih `23:59:59+07:00` |
| `date_range` | `date_from` dan `date_to` (`YYYY-MM-DD`) | `date_from 00:00:00+07:00` sampai `date_to 23:59:59+07:00` |

- Tidak tersedia mode tahun (`years[]`), rentang tahun (`year_from`/`year_to`), maupun periode pembanding.
- Untuk kolom bertipe `date` (`contents.created_date`, `contents.upload_date`, `contents.published_date`, `calendar_plans.date`, `kpis.work_date`, `kpis.upload_date`), query menerapkan batas inklusif `[date_from, date_to]` melalui kondisi `>= date_from` dan `< next_day`.
- Untuk kolom bertipe `datetime` (`events.at` dan kolom `*_at` pada `contents`), query menerapkan batas inklusif `[date_from 00:00:00, date_to 23:59:59]` dalam `Asia/Jakarta`.

### Cakupan Filter per Sumber Data

Filter yang tidak dimiliki suatu sumber data tidak diterapkan pada sumber tersebut agar tidak mendistorsi hasil:

| Sumber Data | Periode | `apps[]` | `types[]` | `statuses[]` | `pic_ids[]` | `division_ids[]` |
|---|---|---|---|---|---|---|
| `contents` | Ya (kolom tanggal dipilih pemanggil, default `created_date`; default `archived = false`) | `contents.app` | `contents.type` | `contents.production_status` | `contents.pic_account_id` | `contents.pic_division_id` |
| `kpis` | Ya (default `work_date`, mendukung `upload_date`) | `kpis.app` | `kpis.type` | Tidak berlaku | `kpis.user_id` | `whereExists` via `accounts` (`accounts.id = kpis.user_id`) |
| `calendar_plans` | Ya (`calendar_plans.date`) | `calendar_plans.app` | `calendar_plans.type` | Tidak berlaku | Tidak berlaku | Tidak berlaku |
| `events` | Ya (`events.at`) | `whereExists` via `contents` | `whereExists` via `contents` | `whereExists` via `contents` | `whereExists` via `contents` (`contents.pic_account_id`) | `whereExists` via `contents` (`contents.pic_division_id`) |

Aturan integritas query bersama:

- **Anti-duplikasi target:** `kpis` dan `calendar_plans` selalu dikueri secara terpisah dan tidak pernah digabung dalam satu `JOIN` agregasi. Beberapa baris `kpis` untuk beberapa staff pada satu slot `(app, type, date)` tidak akan menggandakan baris `calendar_plans`.
- **Anti-duplikasi filter relasional:** filter `division_ids[]` pada `kpis` maupun filter dimensi `events` memakai `whereExists` (semi-join), bukan `JOIN`, sedangkan filter `division_ids[]` pada `contents` (deadline monitoring dan antrean produksi) memfilter langsung kolom `contents.pic_division_id` agar perpindahan divisi akun PIC di masa depan tidak menggeser atribusi divisi konten. Endpoint KPI (`kpis` target dan `contentsForKpiQuery` realisasi) tetap memakai divisi akun (`accounts.division_id`) hingga fase kredit KPI (`F8`).
- **Retensi akun nonaktif:** seluruh base query tidak menyaring `accounts.is_active = true`, sehingga data historis milik akun nonaktif tetap terbaca.
- **Akun `division_id = NULL`:** filter konten memakai `contents.pic_division_id` (`NOT NULL`), bukan `accounts.division_id`; akun target KPI dengan `division_id = NULL` tidak cocok dengan filter divisi mana pun. Saat `division_ids[]` kosong, seluruh akun termasuk yang ber-`division_id = NULL` tetap masuk. Tidak ada opsi sintetis "tanpa divisi" di kontrak filter ini (pengelompokan tampilan menjadi tanggung jawab `SAV-29`).

### Blok `filter` dan Standar Response

Setiap endpoint fitur Dashboard membungkus payload di dalam key `data` (Laravel `JsonResource`), menyertakan blok `filter` hasil `CreativeDeskDashboardFilter::toArray()`, mempertahankan nilai `0` sebagai angka `0`, daftar kosong sebagai `[]`, serta field nullable secara eksplisit sebagai `null`.

Contoh blok `filter` untuk `month=2026-11&apps[]=app:1&types[]=Video&statuses[]=creative:1&division_ids[]=1&pic_ids[]=2`:

```json
{
    "data": {
        "filter": {
            "mode": "month",
            "timezone": "Asia/Jakarta",
            "month": "2026-11",
            "date_from": "2026-11-01",
            "date_to": "2026-11-30",
            "start_at": "2026-11-01T00:00:00+07:00",
            "end_at": "2026-11-30T23:59:59+07:00",
            "apps": ["app:1"],
            "types": ["Video"],
            "statuses": ["creative:1"],
            "division_ids": [1],
            "pic_ids": [2]
        }
    }
}
```

Contoh respons data kosong (tetap **200 OK**, angka nol tetap `0`, daftar kosong `[]`, field nullable eksplisit `null`):

```json
{
    "data": {
        "filter": {
            "mode": "date_range",
            "timezone": "Asia/Jakarta",
            "month": null,
            "date_from": "2026-11-01",
            "date_to": "2026-11-15",
            "start_at": "2026-11-01T00:00:00+07:00",
            "end_at": "2026-11-15T23:59:59+07:00",
            "apps": ["app:1"],
            "types": [],
            "statuses": [],
            "division_ids": [],
            "pic_ids": []
        },
        "total": 0,
        "items": [],
        "summary": null
    }
}
```

## Respons Error

### 401 Unauthenticated

Dikembalikan oleh handler global `bootstrap/app.php` ketika request dikirim tanpa sesi login:

```json
{
    "message": "Silakan login terlebih dahulu."
}
```

### 422 Unprocessable Entity

Menggunakan format validasi standar Laravel (`message` + `errors`). Contoh saat menggabungkan mode `month` dengan `date_from`/`date_to`:

```json
{
    "message": "Pilih salah satu filter periode saja: bulan atau rentang tanggal.",
    "errors": {
        "filter": [
            "Pilih salah satu filter periode saja: bulan atau rentang tanggal."
        ]
    }
}
```

Ringkasan kondisi 422:

| Kondisi | Key Error | Pesan |
|---|---|---|
| Mengirim `month` bersama `date_from` atau `date_to` | `filter` | `Pilih salah satu filter periode saja: bulan atau rentang tanggal.` |
| Format `month` bukan `YYYY-MM` | `month` | `Bulan harus berformat YYYY-MM.` |
| Hanya mengirim salah satu dari `date_from` / `date_to` | `date_from` / `date_to` | `Tanggal mulai wajib diisi.` / `Tanggal akhir wajib diisi.` |
| Format `date_from` atau `date_to` bukan `YYYY-MM-DD` / tanggal tidak valid | `date_from` / `date_to` | `Tanggal mulai harus berformat YYYY-MM-DD.` / `Tanggal akhir harus berformat YYYY-MM-DD.` |
| `date_to` lebih awal dari `date_from` | `date_to` | `Tanggal akhir tidak boleh sebelum tanggal mulai.` |
| Nilai `apps[]` tidak ada di `options(key=app)` | `apps.0` | `Apps tidak ditemukan.` |
| Nilai `types[]` di luar `Video`, `Carousel`, `Singlepost` | `types.0` | `Tipe konten tidak valid.` |
| Nilai `statuses[]` tidak ada di `options(key=creative)` | `statuses.0` | `Status Produksi tidak ditemukan.` |
| Nilai `division_ids[]` tidak ada di `divisions.id` | `division_ids.0` | `Divisi tidak ditemukan.` |
| Nilai `pic_ids[]` tidak ada di `accounts.id` | `pic_ids.0` | `PIC Produksi tidak ditemukan.` |
| Nilai duplikat pada array multi-value | `apps.1`, `types.1`, dst. | `:attribute tidak boleh dipilih lebih dari sekali.` |
| Parameter multi-value dikirim bukan sebagai array | `apps`, `types`, dst. | `:attribute harus berupa daftar.` |

## Panduan Penggunaan untuk Endpoint Fitur Backend

Endpoint fitur Dashboard (`SAV-20`, `SAV-23`, `SAV-26`, `SAV-29`) memakai `CreativeDeskDashboardFilterRequest` pada controller dan `CreativeDeskDashboardRepository` di service:

```php
use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Repositories\CreativeDeskDashboardRepository;

// Di Controller:
public function __invoke(CreativeDeskDashboardFilterRequest $request)
{
    $filter = $request->filter();

    // Kirim $filter ke service fitur masing-masing.
    // Sertakan 'filter' => $filter->toArray() pada Resource response.
}

// Di Service (menggunakan CreativeDeskDashboardRepository):
$contents = $this->repository->contentsQuery($filter, dateColumn: 'upload_date');
$kpis = $this->repository->kpisQuery($filter, dateColumn: 'work_date');
$calendarPlans = $this->repository->calendarPlansQuery($filter);
$events = $this->repository->eventsQuery($filter);
```

- Pilih `dateColumn` pada `contentsQuery` sesuai definisi fitur (`created_date`, `upload_date`, `published_date`, `script_ready_at`, `talent_done_at`, `production_done_at`, `link_at`, atau `null` jika logika tanggal diterapkan khusus oleh fitur).
- Pilih `dateColumn` pada `kpisQuery` (`work_date`, `upload_date`, atau `null`).
- Agregasikan `kpisQuery($filter)` dan `calendarPlansQuery($filter)` secara terpisah; jangan menggabungkan keduanya dalam satu `JOIN`.

## Perubahan kontrak (SAV-55 review)

Penyelarasan istilah Dashboard agar konsisten dengan modul Create Konten (`Editor` -> `PIC Produksi`). Parameter lama `editor_ids[]` tidak lagi dibaca atau disaring:

| Elemen | Nama Lama | Nama Baru |
|---|---|---|
| Query parameter filter | `editor_ids[]` | `pic_ids[]` |
| Opsi master `/filters` | `data.editors` | `data.pics` |
| Key blok `data.filter` | `editor_ids` | `pic_ids` |
| Kolom database rujukan | `contents.editor_account_id` | `contents.pic_account_id` |
| Sumber kredit KPI di konten | Realisasi lama via `script_ready_at` / `production_done_at` | `contents.pic_account_id` & `contents.pic_division_id` saat status `Posted` per `contents.upload_date` (PIC dikunci selama `Posted`) |
| Filter `division_ids[]` (`contents`) | Via `accounts.division_id` pemilik PIC | `contents.pic_division_id` (KPI tetap `accounts.division_id` hingga F8) |
