<?php

namespace Database\Seeders;

use App\Models\TaskCategory;
use Illuminate\Database\Seeder;

class TaskCategorySeeder extends Seeder
{
    /**
     * Category code => [name, description].
     */
    public const CATEGORIES = [
        'administrasi' => ['Administrasi', 'Surat, kontrak, MoU, input data, pengarsipan, dan pengelolaan dokumen.'],
        'desain' => ['Desain', 'Poster, banner, ilustrasi, UI/UX, dan desain grafis.'],
        'produksi-konten' => ['Produksi Konten', 'Video, artikel, copywriting, script, fotografi, dan editing konten.'],
        'pengembangan' => ['Pengembangan', 'Pembuatan fitur, pengembangan sistem atau produk, dan perbaikan bug.'],
        'operasional' => ['Operasional', 'Pelaksanaan kegiatan, publikasi, aktivasi promo, pelaksanaan campaign, dan pemeliharaan rutin.'],
        'perencanaan' => ['Perencanaan', 'Penyusunan strategi, konsep, jadwal, target, dan program kerja.'],
        'riset-analisis' => ['Riset & Analisis', 'Riset pasar, benchmarking, survei, investigasi, dan analisis data.'],
        'laporan-evaluasi' => ['Laporan & Evaluasi', 'Rekapitulasi, laporan berkala, monitoring, audit, dan evaluasi pencapaian.'],
        TaskCategory::CODE_OTHER => ['Lainnya', 'Pekerjaan yang tidak tercakup dalam kategori yang tersedia.'],
    ];

    /**
     * Add the default categories that were never there. Changes, deactivations, and deletions made in the
     * application are left alone; only an empty description is filled in.
     */
    public function run(): void
    {
        foreach (self::CATEGORIES as $code => [$name, $description]) {
            $category = TaskCategory::withTrashed()->where('code', $code)->first();

            if ($category === null) {
                if (! TaskCategory::withTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                    TaskCategory::create(['code' => $code, 'name' => $name, 'description' => $description]);
                }
            } elseif ($category->description === null) {
                $category->update(['description' => $description]);
            }
        }
    }
}
