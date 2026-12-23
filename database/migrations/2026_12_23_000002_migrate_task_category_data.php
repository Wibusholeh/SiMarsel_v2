<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-time move of the earlier categories and unfinished tasks to the new rules; TaskCategorySeeder only adds
 * missing default categories. Tasks keep the category they already have, and Done tasks are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Every default name, so that migrating again after a rollback gives the categories their codes back.
        $codes = [
            'Administrasi' => 'administrasi', 'Desain' => 'desain', 'Produksi Konten' => 'produksi-konten',
            'Pengembangan' => 'pengembangan', 'Operasional' => 'operasional', 'Perencanaan' => 'perencanaan',
            'Riset & Analisis' => 'riset-analisis', 'Laporan & Evaluasi' => 'laporan-evaluasi', 'Lainnya' => 'lainnya',
        ];

        foreach ($codes as $name => $code) {
            DB::table('task_categories')->where('name', $name)->update(['code' => $code]);
        }

        DB::table('task_categories')->whereIn('name', ['Konten', 'Development', 'Campaign', 'Riset'])
            ->update(['is_active' => false]);

        foreach (DB::table('task_categories')->whereNull('code')->pluck('id') as $id) {
            DB::table('task_categories')->where('id', $id)->update(['code' => "kategori-{$id}"]);
        }

        DB::table('tasks')->where('status', '<>', 'done')->update(['requires_review' => true, 'evidence_required' => true]);

        $this->grantCategoryPermission();
    }

    /**
     * Not reverted: which tasks required review before is not recorded.
     */
    public function down(): void {}

    private function grantCategoryPermission(): void
    {
        $roleIds = DB::table('roles')->whereIn('code_role', ['ADM', 'MGR', 'SPV'])->pluck('id');

        if ($roleIds->isEmpty()) {
            return;
        }

        DB::table('permissions')->insertOrIgnore([
            'code' => 'task_category.manage',
            'description' => 'Mengelola master kategori pekerjaan.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->where('code', 'task_category.manage')->value('id');

        DB::table('role_permissions')->insertOrIgnore(
            $roleIds->map(fn ($roleId) => ['role_id' => $roleId, 'permission_id' => $permissionId])->all(),
        );
    }
};
