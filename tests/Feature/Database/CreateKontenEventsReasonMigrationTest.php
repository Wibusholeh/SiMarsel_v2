<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rollback and re-apply checks for the SAV-42 events.reason migration without RefreshDatabase,
 * avoiding MySQL implicit DDL commits inside a test transaction.
 */
class CreateKontenEventsReasonMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_25_110000_add_reason_to_events_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        // Force any subsequent RefreshDatabase test class to rebuild from a clean schema.
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_reason_migration_rolls_back_and_reapplies_while_preserving_existing_events(): void
    {
        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $staffRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $actor = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $contentId = DB::table('contents')->insertGetId([
            'title' => 'Video Edukasi',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => null,
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $actor->id,
            'pic_account_id' => $actor->id,
            'pic_division_id' => $actor->division_id,
            'archived' => false,
            'revision' => 1,
        ]);

        DB::table('events')->insert([
            'content_id' => $contentId,
            'user_id' => $actor->id,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:2',
            'reason' => null,
            'at' => '2026-11-25 12:00:00',
        ]);

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATION])->assertSuccessful();

        $this->assertFalse(Schema::hasColumn('events', 'reason'));
        $this->assertSame(1, DB::table('events')->where('content_id', $contentId)->count());

        $this->artisan('migrate', ['--path' => self::MIGRATION])->assertSuccessful();

        $this->assertTrue(Schema::hasColumn('events', 'reason'));
        $row = DB::table('events')->where('content_id', $contentId)->first();
        $this->assertSame('production_status', $row->field);
        $this->assertNull($row->reason);
    }
}
