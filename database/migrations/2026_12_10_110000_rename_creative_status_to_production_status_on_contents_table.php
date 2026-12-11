<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'creative_status')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->renameColumn('creative_status', 'production_status');
            });
            // Separate blueprint: SQLite compiles renameIndex from the schema before the column rename runs.
            Schema::table('contents', function (Blueprint $table) {
                $table->renameIndex('contents_creative_status_archived_index', 'contents_production_status_archived_index');
            });
        }

        if (Schema::hasTable('events')) {
            DB::table('events')
                ->where('field', 'creative_status')
                ->update(['field' => 'production_status']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('events')) {
            DB::table('events')
                ->where('field', 'production_status')
                ->update(['field' => 'creative_status']);
        }

        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'production_status')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->renameIndex('contents_production_status_archived_index', 'contents_creative_status_archived_index');
            });
            Schema::table('contents', function (Blueprint $table) {
                $table->renameColumn('production_status', 'creative_status');
            });
        }
    }
};
