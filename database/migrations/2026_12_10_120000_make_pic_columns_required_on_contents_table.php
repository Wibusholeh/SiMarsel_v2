<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missing = DB::table('contents')
            ->where(fn ($query) => $query->whereNull('pic_account_id')->orWhereNull('pic_division_id'))
            ->count();

        // Refuse instead of guessing a PIC: credit and assignment history must stay truthful.
        if ($missing > 0) {
            throw new RuntimeException("{$missing} konten belum memiliki pic_account_id atau pic_division_id. Isi PIC Produksi lewat PATCH /api/creative-desk/contents/{content}/pic sebelum menjalankan migration ini.");
        }

        Schema::table('contents', function (Blueprint $table) {
            $table->unsignedBigInteger('pic_account_id')->nullable(false)->change();
            $table->unsignedBigInteger('pic_division_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('contents', function (Blueprint $table) {
            $table->unsignedBigInteger('pic_account_id')->nullable()->change();
            $table->unsignedBigInteger('pic_division_id')->nullable()->change();
        });
    }
};
