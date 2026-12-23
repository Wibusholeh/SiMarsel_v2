<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_categories', function (Blueprint $table) {
            $table->string('code', 120)->nullable()->unique()->after('id');
            $table->text('description')->nullable()->after('name');
            $table->boolean('is_active')->default(true)->after('description');
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('accounts')->nullOnDelete();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->text('category_other_description')->nullable()->after('category_id');
            $table->boolean('requires_review')->default(true)->change();
            $table->boolean('evidence_required')->default(true)->change();
            $table->dropForeign(['category_id']);
            $table->foreign('category_id')->references('id')->on('task_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->foreign('category_id')->references('id')->on('task_categories')->nullOnDelete();
            $table->boolean('requires_review')->default(false)->change();
            $table->boolean('evidence_required')->default(false)->change();
            $table->dropColumn('category_other_description');
        });

        Schema::table('task_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'description', 'is_active']);
        });
    }
};
