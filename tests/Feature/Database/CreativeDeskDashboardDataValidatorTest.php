<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Services\CreativeDeskDashboardDataValidator;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CreativeDeskDashboardDataValidatorTest extends TestCase
{
    use RefreshDatabase;

    private Account $marketingAccount;

    private Account $creativeAccount;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->marketingAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativeAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_validator_passes_on_healthy_schema_and_stays_read_only(): void
    {
        $contentId = $this->insertContent();

        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 3,
            'color' => '#3A5A40',
        ]);

        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-30',
            'upload_date' => '2026-12-01',
            'amount' => 2,
        ]);

        DB::table('events')->insert([
            'content_id' => $contentId,
            'user_id' => $this->marketingAccount->id,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => '2026-12-02',
            'at' => '2026-11-30 10:00:00',
        ]);

        $beforeCounts = $this->tableRowCounts();

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();

        $this->assertCount(16, $results);
        $this->assertTrue($validator->passed($results));
        $this->assertSame($beforeCounts, $this->tableRowCounts());

        $byKey = collect($results)->keyBy('key');
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['timezone']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['tables']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['columns']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['indexes']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['foreign_keys']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['events_reason']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['master_options']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['accounts_divisions']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['contents_domain']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['target_logical_refs']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['orphan_refs']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['duplicate_grain']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['kpi_plan_overlap']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['inactive_history']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['nullable_impact']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['row_counts']['status']);
    }

    public function test_validator_detects_missing_tables_and_skips_dependent_checks_safely(): void
    {
        Schema::drop('kpis');
        Schema::drop('calendar_plans');

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['tables']['status']);
        $this->assertStringContainsString('kpis', $byKey['tables']['detail']);
        $this->assertStringContainsString('calendar_plans', $byKey['tables']['detail']);
        $this->assertSame(CreativeDeskDashboardDataValidator::SKIP, $byKey['target_logical_refs']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::SKIP, $byKey['kpi_plan_overlap']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::SKIP, $byKey['duplicate_grain']['status']);
    }

    public function test_validator_detects_missing_columns_and_missing_indexes_without_sql_exceptions(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            // MySQL keeps the composite unique as the index behind the user_id foreign key, so give the key its own index first.
            $table->index('user_id');
            $table->dropUnique('kpis_user_kpi_type_app_type_work_date_unique');
            $table->dropIndex('kpis_app_type_work_date_index');
            $table->dropColumn('work_date');
        });

        Schema::table('contents', function (Blueprint $table) {
            $table->dropIndex('contents_upload_date_index');
        });

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['columns']['status']);
        $this->assertStringContainsString('kpis.work_date', $byKey['columns']['detail']);
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['indexes']['status']);
        $this->assertStringContainsString('contents(upload_date)', $byKey['indexes']['detail']);
        $this->assertSame(CreativeDeskDashboardDataValidator::SKIP, $byKey['kpi_plan_overlap']['status']);
        $this->assertSame(CreativeDeskDashboardDataValidator::SKIP, $byKey['duplicate_grain']['status']);
    }

    public function test_validator_fails_when_history_foreign_key_uses_cascade_delete(): void
    {
        Schema::drop('events');
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('field', 255);
            $table->longText('from_value')->nullable();
            $table->longText('to_value')->nullable();
            $table->dateTime('at');
            $table->index(['content_id', 'at'], 'events_content_at_index');
        });

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['foreign_keys']['status']);
        $this->assertStringContainsString('events.content_id', $byKey['foreign_keys']['detail']);
        $this->assertStringContainsString('cascade', $byKey['foreign_keys']['detail']);
    }

    public function test_validator_fails_on_wrong_timezone_or_separate_users_table(): void
    {
        config(['app.timezone' => 'UTC']);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['timezone']['status']);
        $this->assertStringContainsString('UTC', $byKey['timezone']['detail']);
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['tables']['status']);
        $this->assertStringContainsString('users', $byKey['tables']['detail']);
    }

    public function test_validator_detects_cross_key_option_mismatch_invalid_type_and_logical_app_orphans(): void
    {
        $this->insertContent([
            'type' => 'Story',
            'app' => 'talent:1',
            'priority' => 'priority:999',
        ]);

        DB::table('calendar_plans')->insert([
            'app' => 'app:999',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 3,
        ]);

        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'unknown',
            'app' => 'talent:1',
            'type' => 'Carousel',
            'work_date' => '2026-11-30',
            'upload_date' => '2026-12-01',
            'amount' => 2,
        ]);

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['contents_domain']['status']);
        $this->assertStringContainsString('contents.type', $byKey['contents_domain']['detail']);
        $this->assertStringContainsString('contents.app', $byKey['contents_domain']['detail']);
        $this->assertStringContainsString('contents.priority', $byKey['contents_domain']['detail']);

        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['target_logical_refs']['status']);
        $this->assertStringContainsString('calendar_plans.app', $byKey['target_logical_refs']['detail']);
        $this->assertStringContainsString('kpis.app', $byKey['target_logical_refs']['detail']);
        $this->assertStringContainsString('kpis.kpi_type', $byKey['target_logical_refs']['detail']);
    }

    public function test_validator_detects_orphan_account_content_and_division_references(): void
    {
        $conn = 'validator_orphans';
        config(["database.connections.{$conn}" => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        try {
            $schema = Schema::connection($conn);
            $db = DB::connection($conn);

            $schema->create('divisions', function (Blueprint $table) {
                $table->id();
                $table->string('code_division', 50);
                $table->string('name', 100);
            });
            $schema->create('accounts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('division_id')->nullable();
                $table->string('fullname');
                $table->string('username');
                $table->boolean('is_active')->default(true);
            });
            $schema->create('options', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('key', 20);
                $table->string('label');
                $table->string('semantic')->default('');
                $table->integer('sort')->default(0);
                $table->boolean('archived')->default(false);
                $table->string('category')->nullable();
            });
            $schema->create('contents', function (Blueprint $table) {
                $table->id();
                $table->text('title');
                $table->string('app', 64);
                $table->string('type', 20);
                $table->unsignedInteger('type_no')->nullable();
                $table->date('created_date');
                $table->date('upload_date')->nullable();
                $table->string('talent_status', 64)->nullable();
                $table->string('talent_name', 64)->nullable();
                $table->string('production_status', 64);
                $table->string('priority', 64)->default('priority:1');
                $table->unsignedBigInteger('marketing_user_id')->nullable();
                $table->unsignedBigInteger('pic_account_id')->nullable();
                $table->unsignedBigInteger('published_by')->nullable();
            });
            $schema->create('kpis', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('kpi_type', 20);
                $table->string('app', 64);
                $table->string('type', 20);
                $table->date('work_date');
                $table->date('upload_date');
                $table->unsignedInteger('amount');
            });
            $schema->create('calendar_plans', function (Blueprint $table) {
                $table->string('app', 64);
                $table->string('type', 20);
                $table->date('date');
                $table->unsignedInteger('amount')->nullable();
                $table->string('color', 30)->nullable();
            });
            $schema->create('events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('content_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('field');
                $table->longText('from_value')->nullable();
                $table->longText('to_value')->nullable();
                $table->dateTime('at');
            });

            $accountId = $db->table('accounts')->insertGetId([
                'role_id' => 2,
                'division_id' => 99999,
                'fullname' => 'Orphan Division Account',
                'username' => 'orphan.div',
                'is_active' => true,
            ]);

            $db->table('contents')->insert([
                [
                    'title' => 'Konten Orphan 1',
                    'app' => 'app:1',
                    'type' => 'Video',
                    'type_no' => 7,
                    'created_date' => '2026-11-30',
                    'upload_date' => '2026-12-01',
                    'production_status' => 'creative:1',
                    'priority' => 'priority:1',
                    'pic_account_id' => 99999,
                ],
                [
                    'title' => 'Konten Duplikat TypeNo',
                    'app' => 'app:1',
                    'type' => 'Video',
                    'type_no' => 7,
                    'created_date' => '2026-11-30',
                    'upload_date' => '2026-12-01',
                    'production_status' => 'creative:1',
                    'priority' => 'priority:1',
                    'pic_account_id' => $accountId,
                ],
            ]);

            $db->table('calendar_plans')->insert([
                ['app' => 'app:1', 'type' => 'Video', 'date' => '2026-11-30', 'amount' => 2],
                ['app' => 'app:1', 'type' => 'Video', 'date' => '2026-11-30', 'amount' => 3],
            ]);

            $db->table('kpis')->insert([
                [
                    'user_id' => 99999,
                    'kpi_type' => 'marketing',
                    'app' => 'app:1',
                    'type' => 'Video',
                    'work_date' => '2026-11-30',
                    'upload_date' => '2026-12-01',
                    'amount' => 1,
                ],
                [
                    'user_id' => 99999,
                    'kpi_type' => 'marketing',
                    'app' => 'app:1',
                    'type' => 'Video',
                    'work_date' => '2026-11-30',
                    'upload_date' => '2026-12-02',
                    'amount' => 2,
                ],
            ]);

            $db->table('events')->insert([
                'content_id' => 99999,
                'user_id' => $accountId,
                'field' => 'production_status',
                'from_value' => 'creative:1',
                'to_value' => 'creative:2',
                'at' => '2026-11-30 10:15:00',
            ]);

            $validator = app(CreativeDeskDashboardDataValidator::class);
            $results = $validator->validate($conn);
            $byKey = collect($results)->keyBy('key');

            $this->assertFalse($validator->passed($results));
            $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['accounts_divisions']['status']);
            $this->assertStringContainsString('orphan', strtolower($byKey['accounts_divisions']['detail']));

            $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['orphan_refs']['status']);
            $this->assertStringContainsString('contents.pic_account_id', $byKey['orphan_refs']['detail']);
            $this->assertStringContainsString('kpis.user_id', $byKey['orphan_refs']['detail']);
            $this->assertStringContainsString('events.content_id', $byKey['orphan_refs']['detail']);

            $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['duplicate_grain']['status']);
            $this->assertStringContainsString('calendar_plans', $byKey['duplicate_grain']['detail']);
            $this->assertStringContainsString('kpis', $byKey['duplicate_grain']['detail']);
            $this->assertStringContainsString('contents', $byKey['duplicate_grain']['detail']);

            $this->assertSame(CreativeDeskDashboardDataValidator::WARN, $byKey['master_options']['status']);
        } finally {
            DB::purge($conn);
        }
    }

    public function test_validator_fails_when_events_reason_or_upload_date_is_not_nullable(): void
    {
        $validator = app(CreativeDeskDashboardDataValidator::class);
        $conn = 'validator_nullability';
        config(["database.connections.{$conn}" => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        try {
            Schema::connection($conn)->create('events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('content_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('field', 255);
                $table->longText('from_value')->nullable();
                $table->longText('to_value')->nullable();
                $table->text('reason')->default('');
                $table->dateTime('at');
                $table->index(['content_id', 'field'], 'events_content_field_index');
            });

            Schema::connection($conn)->create('contents', function (Blueprint $table) {
                $table->id();
                $table->date('upload_date');
            });

            $results = $validator->validate($conn);
            $nullabilityResults = collect($results)->keyBy('key');

            $this->assertFalse($validator->passed($results));
            $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $nullabilityResults['events_reason']['status']);
            $this->assertStringContainsString('nullable', $nullabilityResults['events_reason']['detail']);
            $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $nullabilityResults['columns']['status']);
            $this->assertStringContainsString('contents.upload_date harus nullable', $nullabilityResults['columns']['detail']);
        } finally {
            DB::purge($conn);
        }
    }

    public function test_validator_fails_when_events_reason_index_is_missing(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('events_content_field_index');
        });

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['events_reason']['status']);
        $this->assertStringContainsString('events(content_id, field)', $byKey['events_reason']['detail']);
    }

    public function test_validator_fails_when_events_reason_column_is_missing(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('reason');
        });

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertFalse($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::FAIL, $byKey['events_reason']['status']);
        $this->assertStringContainsString('events.reason', $byKey['events_reason']['detail']);
    }

    public function test_kpi_calendar_plan_sync_passes_when_multiple_marketing_kpis_match_plan_and_ignores_creative_kpis(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $secondMarketing = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingAccount->division_id,
            'fullname' => 'Raka Marketing',
            'username' => 'raka.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 5,
        ]);

        DB::table('kpis')->insert([
            [
                'user_id' => $this->marketingAccount->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 2,
            ],
            [
                'user_id' => $secondMarketing->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 3,
            ],
            [
                'user_id' => $this->creativeAccount->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 4,
            ],
        ]);

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertTrue($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['kpi_plan_overlap']['status']);
        $this->assertStringContainsString('asumsi DECISION-01', $byKey['kpi_plan_overlap']['check']);
        $this->assertStringContainsString('1 slot KPI Marketing selaras', $byKey['kpi_plan_overlap']['detail']);
        $this->assertStringContainsString('asumsi DECISION-01', $byKey['kpi_plan_overlap']['detail']);
    }

    public function test_kpi_calendar_plan_sync_warns_on_drift_and_shows_example_slots(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $secondMarketing = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingAccount->division_id,
            'fullname' => 'Raka Marketing',
            'username' => 'raka.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 4,
        ]);

        DB::table('kpis')->insert([
            [
                'user_id' => $this->marketingAccount->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 2,
            ],
            [
                'user_id' => $secondMarketing->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 3,
            ],
            [
                'user_id' => $this->creativeAccount->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 9,
            ],
            [
                'user_id' => $this->marketingAccount->id,
                'kpi_type' => 'marketing',
                'app' => 'app:2',
                'type' => 'Carousel',
                'work_date' => '2026-12-01',
                'upload_date' => '2026-12-02',
                'amount' => 3,
            ],
        ]);

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertTrue($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::WARN, $byKey['kpi_plan_overlap']['status']);
        $this->assertStringContainsString('2 dari 2 slot', $byKey['kpi_plan_overlap']['detail']);
        $this->assertStringContainsString('asumsi DECISION-01', $byKey['kpi_plan_overlap']['detail']);
        $this->assertStringContainsString('app:1/Video/2026-11-30 (plan=4, kpi_mkt=5)', $byKey['kpi_plan_overlap']['detail']);
        $this->assertStringContainsString('app:2/Carousel/2026-12-01 (plan=tidak ada, kpi_mkt=3)', $byKey['kpi_plan_overlap']['detail']);
    }

    public function test_kpi_calendar_plan_sync_uses_stored_kpi_type_even_after_staff_transfers_division(): void
    {
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 5,
        ]);

        DB::table('kpis')->insert([
            'user_id' => $this->marketingAccount->id,
            'kpi_type' => 'marketing',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-30',
            'upload_date' => '2026-12-01',
            'amount' => 5,
        ]);

        // Transferring the staff to Creative must not break historical Marketing KPI sync.
        $this->marketingAccount->update(['division_id' => $this->creativeAccount->division_id]);

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertTrue($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['kpi_plan_overlap']['status']);
        $this->assertStringContainsString('1 slot KPI Marketing selaras', $byKey['kpi_plan_overlap']['detail']);
    }

    public function test_validator_warns_on_inactive_history_nullable_impacts_and_unassigned_division(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Tanpa Divisi',
            'username' => 'tanpa.divisi',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->insertContent([
            'upload_date' => null,
            'marketing_user_id' => $this->marketingAccount->id,
        ]);

        $this->insertContent([
            'title' => 'Konten PIC Nonaktif',
            'pic_account_id' => $this->creativeAccount->id,
        ]);

        DB::table('calendar_plans')->insert([
            [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-11-30',
                'amount' => 2,
            ],
            [
                'app' => 'app:2',
                'type' => 'Carousel',
                'date' => '2026-11-30',
                'amount' => null,
            ],
        ]);

        DB::table('kpis')->insert([
            [
                'user_id' => $this->marketingAccount->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 2,
            ],
            [
                'user_id' => $this->creativeAccount->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 3,
            ],
        ]);

        $this->creativeAccount->update(['is_active' => false]);

        $validator = app(CreativeDeskDashboardDataValidator::class);
        $results = $validator->validate();
        $byKey = collect($results)->keyBy('key');

        $this->assertTrue($validator->passed($results));
        $this->assertSame(CreativeDeskDashboardDataValidator::WARN, $byKey['accounts_divisions']['status']);
        $this->assertStringContainsString('division_id=NULL: 1', $byKey['accounts_divisions']['detail']);

        $this->assertSame(CreativeDeskDashboardDataValidator::PASS, $byKey['kpi_plan_overlap']['status']);

        $this->assertSame(CreativeDeskDashboardDataValidator::WARN, $byKey['inactive_history']['status']);
        $this->assertStringContainsString('1 akun nonaktif', $byKey['inactive_history']['detail']);

        $this->assertSame(CreativeDeskDashboardDataValidator::WARN, $byKey['nullable_impact']['status']);
        $this->assertStringContainsString('contents.upload_date=1', $byKey['nullable_impact']['detail']);
        $this->assertStringNotContainsString('contents.pic_account_id', $byKey['nullable_impact']['detail']);
        $this->assertStringContainsString('calendar_plans.amount=1', $byKey['nullable_impact']['detail']);
    }

    public function test_artisan_command_outputs_table_json_and_failure_exit_codes(): void
    {
        $this->artisan('creative-desk:validate-dashboard-data')
            ->expectsOutputToContain('Validasi lulus')
            ->assertSuccessful();

        $exitCode = Artisan::call('creative-desk:validate-dashboard-data', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $payload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($payload['passed']);
        $this->assertSame(0, $payload['summary']['fail']);
        $this->assertGreaterThan(0, $payload['summary']['pass']);
        $this->assertCount($payload['summary']['total'], $payload['results']);

        $this->artisan('creative-desk:validate-dashboard-data', ['--connection' => 'unknown_conn'])
            ->expectsOutputToContain('unknown_conn')
            ->assertFailed();

        // footage and events still reference contents; MySQL refuses the drop unless foreign key checks are off.
        Schema::withoutForeignKeyConstraints(fn () => Schema::drop('contents'));

        $this->artisan('creative-desk:validate-dashboard-data')
            ->expectsOutputToContain('Validasi gagal')
            ->assertFailed();

        $failedJsonExit = Artisan::call('creative-desk:validate-dashboard-data', ['--json' => true]);
        $this->assertSame(1, $failedJsonExit);
        $failedPayload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($failedPayload['passed']);
        $this->assertGreaterThan(0, $failedPayload['summary']['fail']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Validasi Dashboard',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-30',
            'upload_date' => '2026-12-02',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->creativeAccount->id,
            'pic_division_id' => $this->creativeAccount->division_id,
            'archived' => false,
            'revision' => 1,
        ], $overrides));
    }

    /**
     * @return array<string, int>
     */
    private function tableRowCounts(): array
    {
        return collect(['accounts', 'divisions', 'options', 'contents', 'kpis', 'calendar_plans', 'events'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
            ->all();
    }
}
