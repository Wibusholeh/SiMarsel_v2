<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentScriptLatenessTest extends TestCase
{
    use RefreshDatabase;

    private Account $actor;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $staffRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $this->actor = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_null_production_start_date_returns_null_script_due_date_and_script_late(): void
    {
        // (a) production_start_date null produces null script_due_date and null script_late, even for Trend/Urgent.
        $regular = Content::factory()->create([
            'production_start_date' => null,
            'script_ready_at' => null,
            'priority' => 'priority:1',
        ]);

        $trend = Content::factory()->create([
            'production_start_date' => null,
            'script_ready_at' => null,
            'priority' => 'priority:2',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$regular->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.production_start_date', null)
            ->assertJsonPath('data.script_due_date', null)
            ->assertJsonPath('data.script_late', null);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$trend->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.production_start_date', null)
            ->assertJsonPath('data.script_due_date', null)
            ->assertJsonPath('data.script_late', null);
    }

    public function test_script_ready_on_h_minus_3_due_date_is_not_late(): void
    {
        // (b) Start 2026-12-10, script Ready on 2026-12-07 10:00 WIB -> due 2026-12-07, script_late false.
        $content = Content::factory()->create([
            'production_start_date' => '2026-12-10',
            'script_ready_at' => CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'),
            'priority' => 'priority:1',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.production_start_date', '2026-12-10')
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', false);
    }

    public function test_script_ready_after_h_minus_3_due_date_is_late(): void
    {
        // (c) Start 2026-12-10, script Ready on 2026-12-08 WIB -> script_late true.
        $content = Content::factory()->create([
            'production_start_date' => '2026-12-10',
            'script_ready_at' => CarbonImmutable::create(2026, 12, 8, 9, 0, 0, 'Asia/Jakarta'),
            'priority' => 'priority:1',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.production_start_date', '2026-12-10')
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', true);
    }

    public function test_unready_script_crosses_midnight_wib_boundary_for_lateness(): void
    {
        // (d) Start 2026-12-10, script not Ready: 2026-12-07 23:59 WIB false -> 2026-12-08 00:01 WIB true.
        $content = Content::factory()->create([
            'production_start_date' => '2026-12-10',
            'script_ready_at' => null,
            'priority' => 'priority:1',
        ]);

        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 23, 59, 0, 'Asia/Jakarta'));

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', false);

        $this->travelTo(CarbonImmutable::create(2026, 12, 8, 0, 1, 0, 'Asia/Jakarta'));

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', true);
    }

    public function test_script_due_date_handles_cross_month_and_cross_year_calendar_days(): void
    {
        // (e) Cross-month 2027-03-02 -> 2027-02-27; cross-year 2027-01-02 -> 2026-12-30.
        $crossMonth = Content::factory()->create([
            'production_start_date' => '2027-03-02',
            'script_ready_at' => CarbonImmutable::create(2027, 2, 27, 15, 0, 0, 'Asia/Jakarta'),
        ]);

        $crossYear = Content::factory()->create([
            'production_start_date' => '2027-01-02',
            'script_ready_at' => CarbonImmutable::create(2026, 12, 31, 8, 0, 0, 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$crossMonth->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2027-02-27')
            ->assertJsonPath('data.script_late', false);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$crossYear->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2026-12-30')
            ->assertJsonPath('data.script_late', true);
    }

    public function test_script_due_date_handles_leap_year_february_calendar_days(): void
    {
        // (f) Leap year 2028-03-02 -> due 2028-02-28 (Feb has 29 days).
        $leapYear = Content::factory()->create([
            'production_start_date' => '2028-03-02',
            'script_ready_at' => CarbonImmutable::create(2028, 2, 28, 12, 0, 0, 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$leapYear->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2028-02-28')
            ->assertJsonPath('data.script_late', false);
    }

    public function test_trend_and_urgent_priorities_are_exempt_from_script_lateness(): void
    {
        // (g) Trend (priority:2) and Urgent (priority:3) never mark script_late true even when past H-3.
        $trendLateReady = Content::factory()->create([
            'production_start_date' => '2026-12-10',
            'script_ready_at' => CarbonImmutable::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta'),
            'priority' => 'priority:2',
        ]);

        $urgentUnready = Content::factory()->create([
            'production_start_date' => '2026-12-10',
            'script_ready_at' => null,
            'priority' => 'priority:3',
        ]);

        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 9, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$trendLateReady->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', false);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$urgentUnready->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.script_due_date', '2026-12-07')
            ->assertJsonPath('data.script_late', false);
    }

    public function test_sync_script_ready_at_follows_leaving_the_script_stage_without_saving(): void
    {
        // (h) syncScriptReadyAt: fill when Status Produksi leaves Script, preserve while out of Script, clear on return.
        $service = app(ContentWorkflowService::class);
        $content = Content::factory()->create([
            'script_ready_at' => null,
        ]);

        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 10, 0, 0, 'Asia/Jakarta'));

        // Leaving Script fills script_ready_at on the model only; caller handles save().
        $service->syncScriptReadyAt($content, 'Execution');
        $this->assertSame(
            '2026-12-05 10:00:00',
            $content->script_ready_at?->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
        );
        $this->assertNull(DB::table('contents')->where('id', $content->id)->value('script_ready_at'));

        $content->save();

        // Moving between later stages preserves the original timestamp even at a later date.
        $this->travelTo(CarbonImmutable::create(2026, 12, 6, 14, 30, 0, 'Asia/Jakarta'));
        $service->syncScriptReadyAt($content, 'Editing');
        $this->assertSame(
            '2026-12-05 10:00:00',
            $content->script_ready_at?->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
        );

        // Returning to Script clears script_ready_at on the model (without auto-saving).
        $service->syncScriptReadyAt($content, 'Script');
        $this->assertNull($content->script_ready_at);
        $this->assertNotNull(DB::table('contents')->where('id', $content->id)->value('script_ready_at'));

        // An unknown or empty semantic never marks the script as ready.
        $fresh = Content::factory()->create(['script_ready_at' => null]);
        $service->syncScriptReadyAt($fresh, null);
        $this->assertNull($fresh->script_ready_at);
        $service->syncScriptReadyAt($fresh, '');
        $this->assertNull($fresh->script_ready_at);
    }

    public function test_drop_script_qc_migration_backfills_script_ready_at_from_first_status_change(): void
    {
        $statusMigration = require database_path('migrations/2026_12_10_100000_drop_script_qc_status_and_rename_shooting_to_execution.php');
        $renameMigration = require database_path('migrations/2026_12_10_110000_rename_creative_status_to_production_status_on_contents_table.php');
        // The script/QC drop migration predates the production_status rename, so it runs against the creative_status column.
        $migration = new class($statusMigration, $renameMigration)
        {
            public function __construct(private object $status, private object $rename) {}

            public function up(): void
            {
                $this->rename->down();
                $this->status->up();
                $this->rename->up();
            }

            public function down(): void
            {
                $this->rename->down();
                $this->status->down();
                $this->rename->up();
            }
        };
        $actor = $this->actor;

        $moved = Content::factory()->create(['production_status' => 'creative:3', 'script_ready_at' => null]);
        ContentEvent::create([
            'content_id' => $moved->id,
            'user_id' => $actor->id,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:2',
            'reason' => null,
            'at' => '2026-12-02 09:00:00',
        ]);
        ContentEvent::create([
            'content_id' => $moved->id,
            'user_id' => $actor->id,
            'field' => 'production_status',
            'from_value' => 'creative:2',
            'to_value' => 'creative:3',
            'reason' => null,
            'at' => '2026-12-03 09:00:00',
        ]);
        $stillScript = Content::factory()->create(['production_status' => 'creative:1', 'script_ready_at' => null]);
        $noHistory = Content::factory()->create(['production_status' => 'creative:3', 'script_ready_at' => null]);

        $migration->up();

        $this->assertSame('2026-12-02 09:00:00', DB::table('contents')->where('id', $moved->id)->value('script_ready_at'));
        $this->assertNull(DB::table('contents')->where('id', $stillScript->id)->value('script_ready_at'));
        $this->assertNull(DB::table('contents')->where('id', $noHistory->id)->value('script_ready_at'));
    }

    public function test_production_start_date_migration_keeps_legacy_rows_null_and_rolls_back_cleanly(): void
    {
        // (i) New migration column exists, legacy rows stay NULL after migrate, down() removes column cleanly.
        $migration = require database_path('migrations/2026_12_07_130000_add_production_start_date_to_contents_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('contents', 'production_start_date'));

        $legacyId = DB::table('contents')->insertGetId([
            'title' => 'Konten Lama Sebelum F7',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-01',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'pic_account_id' => $this->actor->id,
            'pic_division_id' => $this->actor->division_id,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('contents', 'production_start_date'));
        $this->assertNull(DB::table('contents')->where('id', $legacyId)->value('production_start_date'));
    }
}
