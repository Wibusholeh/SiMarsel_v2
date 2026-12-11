<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CreateKontenSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Account $marketingAccount;

    private Account $creativeAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $staffRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->marketingAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativeAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_all_eight_create_konten_tables_and_required_columns_exist_without_separate_users_table(): void
    {
        $this->assertFalse(Schema::hasTable('users'));

        $expected = [
            'options' => ['id', 'key', 'label', 'semantic', 'sort', 'archived', 'category', 'created_at', 'updated_at'],
            'contents' => [
                'id', 'title', 'app', 'type', 'type_no', 'created_date', 'upload_date', 'production_start_date',
                'talent_status', 'talent_name', 'production_status', 'priority',
                'link', 'notes', 'sheet', 'marketing_user_id', 'pic_account_id', 'pic_division_id',
                'script_ready_at', 'talent_done_at', 'production_done_at', 'link_at',
                'published_url', 'published_date', 'published_by', 'archived', 'revision', 'created_at', 'updated_at',
            ],
            'events' => ['id', 'content_id', 'user_id', 'field', 'from_value', 'to_value', 'at'],
            'calendar_plans' => ['app', 'type', 'date', 'amount', 'color', 'created_at', 'updated_at'],
            'kpis' => ['id', 'user_id', 'kpi_type', 'app', 'type', 'work_date', 'upload_date', 'amount', 'created_at', 'updated_at'],
            'user_apps' => ['user_id', 'app'],
            'footage' => ['id', 'content_id', 'app', 'type', 'kind', 'title', 'url', 'file_path', 'mime', 'size', 'uploaded_by', 'created_at', 'updated_at'],
            'drive_folders' => ['app', 'type', 'url', 'created_at', 'updated_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
            $actual = Schema::getColumnListing($table);
            foreach ($columns as $column) {
                $this->assertContains($column, $actual, "Missing column {$table}.{$column}");
            }
        }

        $this->assertFalse(Schema::hasColumn('contents', 'creative_done_at'));
    }

    public function test_production_done_at_rename_migration_preserves_existing_timestamp_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_07_100000_rename_creative_done_at_to_production_done_at_on_contents_table.php');

        $migration->down();
        $this->assertTrue(Schema::hasColumn('contents', 'creative_done_at'));
        $this->assertFalse(Schema::hasColumn('contents', 'production_done_at'));

        $contentId = $this->insertContent([
            'creative_done_at' => '2026-12-03 14:15:00',
        ]);

        $migration->up();
        $this->assertTrue(Schema::hasColumn('contents', 'production_done_at'));
        $this->assertFalse(Schema::hasColumn('contents', 'creative_done_at'));
        $this->assertSame(
            '2026-12-03 14:15:00',
            DB::table('contents')->where('id', $contentId)->value('production_done_at'),
        );
    }

    public function test_production_status_rename_migration_preserves_values_and_event_field_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_10_110000_rename_creative_status_to_production_status_on_contents_table.php');

        $contentId = $this->insertContent(['production_status' => 'creative:3']);
        DB::table('events')->insert([
            'content_id' => $contentId,
            'user_id' => $this->creativeAccount->id,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:3',
            'at' => '2026-12-09 10:00:00',
        ]);

        $migration->down();
        $this->assertTrue(Schema::hasColumn('contents', 'creative_status'));
        $this->assertFalse(Schema::hasColumn('contents', 'production_status'));
        $this->assertTrue(Schema::hasIndex('contents', 'contents_creative_status_archived_index'));
        $this->assertSame('creative:3', DB::table('contents')->where('id', $contentId)->value('creative_status'));
        $this->assertSame(1, DB::table('events')->where('field', 'creative_status')->count());

        $migration->up();
        $this->assertTrue(Schema::hasColumn('contents', 'production_status'));
        $this->assertFalse(Schema::hasColumn('contents', 'creative_status'));
        $this->assertTrue(Schema::hasIndex('contents', 'contents_production_status_archived_index'));
        $this->assertSame('creative:3', DB::table('contents')->where('id', $contentId)->value('production_status'));
        $this->assertSame(0, DB::table('events')->where('field', 'creative_status')->count());
        $this->assertSame(1, DB::table('events')->where('field', 'production_status')->count());
    }

    public function test_pic_required_migration_refuses_null_pic_rows_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_10_120000_make_pic_columns_required_on_contents_table.php');

        $this->assertThrows(fn () => $this->insertContent(['pic_account_id' => null]), QueryException::class);
        $this->assertThrows(fn () => $this->insertContent(['pic_division_id' => null]), QueryException::class);

        $migration->down();
        $nullPicId = $this->insertContent(['pic_account_id' => null, 'pic_division_id' => null]);

        $this->assertThrows(fn () => $migration->up(), RuntimeException::class, '1 konten belum memiliki pic_account_id atau pic_division_id');
        $this->assertSame(1, DB::table('contents')->where('id', $nullPicId)->count());

        DB::table('contents')->where('id', $nullPicId)->update([
            'pic_account_id' => $this->creativeAccount->id,
            'pic_division_id' => $this->creativeAccount->division_id,
        ]);
        $migration->up();

        $this->assertThrows(fn () => $this->insertContent(['pic_account_id' => null]), QueryException::class);
    }

    public function test_option_seeder_populates_all_five_keys_and_is_idempotent(): void
    {
        $this->assertSame(10, DB::table('options')->where('key', 'app')->count());
        $this->assertSame(2, DB::table('options')->where('key', 'talentName')->count());
        $this->assertSame(5, DB::table('options')->where('key', 'talent')->count());
        $this->assertSame(7, DB::table('options')->where('key', 'creative')->count());
        $this->assertSame(3, DB::table('options')->where('key', 'priority')->count());

        DB::table('options')->where('id', 'app:1')->update(['label' => 'JadiASN Custom']);
        $this->seed(CreativeDeskOptionSeeder::class);

        $this->assertSame(27, DB::table('options')->count());
        $this->assertSame('JadiASN Custom', DB::table('options')->where('id', 'app:1')->value('label'));
    }

    public function test_contents_allows_nullable_upload_date_and_enforces_unique_type_no(): void
    {
        $id1 = $this->insertContent(['type' => 'Video', 'type_no' => 1, 'upload_date' => null]);
        $id2 = $this->insertContent(['type' => 'Carousel', 'type_no' => 1, 'upload_date' => '2026-11-30']);

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2);
        $this->assertNull(DB::table('contents')->where('id', $id1)->value('upload_date'));

        $this->expectException(QueryException::class);
        $this->insertContent(['type' => 'Video', 'type_no' => 1]);
    }

    public function test_enforces_unique_kpi_grain_and_composite_primary_keys(): void
    {
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-26',
            'amount' => 3,
        ]);

        // Same staff and slot with a different kpi_type is allowed.
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'marketing',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-26',
            'amount' => 2,
        ]);

        try {
            DB::table('kpis')->insert([
                'user_id' => $this->creativeAccount->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-25',
                'upload_date' => '2026-11-27',
                'amount' => 5,
            ]);
            $this->fail('Duplicate KPI grain must fail');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('kpis')->count());
        }

        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-25',
            'amount' => 4,
            'color' => '#3A5A40',
        ]);

        $this->expectException(QueryException::class);
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-25',
            'amount' => 6,
        ]);
    }

    public function test_foreign_keys_restrict_deleting_referenced_accounts_and_options_and_nullify_footage_content(): void
    {
        $contentId = $this->insertContent([
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->creativeAccount->id,
        ]);

        $footageId = DB::table('footage')->insertGetId([
            'content_id' => $contentId,
            'app' => 'app:1',
            'type' => 'Video',
            'kind' => 'link',
            'title' => 'Raw Footage',
            'url' => 'https://drive.google.com/example',
            'uploaded_by' => $this->creativeAccount->id,
        ]);

        // Deleting an account referenced by contents must be blocked (ON DELETE RESTRICT).
        try {
            DB::table('accounts')->where('id', $this->creativeAccount->id)->delete();
            $this->fail('Deleting referenced PIC account must fail');
        } catch (QueryException) {
            $this->assertDatabaseHas('accounts', ['id' => $this->creativeAccount->id]);
        }

        // Deleting an option referenced by contents must be blocked (ON DELETE RESTRICT).
        try {
            DB::table('options')->where('id', 'app:1')->delete();
            $this->fail('Deleting referenced option must fail');
        } catch (QueryException) {
            $this->assertDatabaseHas('options', ['id' => 'app:1']);
        }

        // Deleting content without events sets footage.content_id to NULL while keeping the footage row.
        DB::table('contents')->where('id', $contentId)->delete();
        $this->assertNull(DB::table('footage')->where('id', $footageId)->value('content_id'));
    }

    public function test_kpis_restrict_physical_account_delete_instead_of_cascading(): void
    {
        DB::table('kpis')->insert([
            'user_id' => $this->marketingAccount->id,
            'kpi_type' => 'marketing',
            'app' => 'app:1',
            'type' => 'Carousel',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-28',
            'amount' => 2,
        ]);

        $this->expectException(QueryException::class);
        DB::table('accounts')->where('id', $this->marketingAccount->id)->delete();
    }

    public function test_kpi_type_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_01_100000_add_kpi_type_to_kpis_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('kpis', 'kpi_type'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('kpis', 'kpi_type'));

        DB::table('kpis')->insert([
            'user_id' => $this->marketingAccount->id,
            'kpi_type' => 'marketing',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-10',
            'upload_date' => '2026-11-12',
            'amount' => 10,
        ]);

        $this->assertSame(
            'marketing',
            DB::table('kpis')->where('user_id', $this->marketingAccount->id)->value('kpi_type'),
        );
    }

    public function test_deactivating_an_account_preserves_historical_content_pic_reference(): void
    {
        $contentId = $this->insertContent(['pic_account_id' => $this->creativeAccount->id]);

        $this->creativeAccount->update(['is_active' => false]);

        $this->assertDatabaseHas('contents', [
            'id' => $contentId,
            'pic_account_id' => $this->creativeAccount->id,
        ]);
        $this->assertFalse($this->creativeAccount->fresh()->is_active);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-11-28',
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
}
