<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ContentStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Account $employee;

    private Account $creativePic;

    private Account $marketing;

    private Account $creativeSupervisor;

    private Account $admin;

    private Account $otherManager;

    private Account $unassignedEmployee;

    private Division $creativeDivision;

    private Division $marketingDivision;

    private Division $otherDivision;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $adminRoleId = Role::where('code_role', Role::ADMIN)->value('id');
        $managerRoleId = Role::where('code_role', Role::MANAGER)->value('id');
        $supervisorRoleId = Role::where('code_role', Role::SUPERVISOR)->value('id');
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->creativeDivision = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->marketingDivision = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->otherDivision = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->employee = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->otherDivision->id,
            'fullname' => 'Rina Operations',
            'username' => 'rina.ops',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativePic = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.edt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->marketing = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativeSupervisor = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Bima Creative SPV',
            'username' => 'bima.spv',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->admin = Account::create([
            'role_id' => $adminRoleId,
            'division_id' => null,
            'fullname' => 'Sari Admin',
            'username' => 'sari.adm',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->otherManager = Account::create([
            'role_id' => $managerRoleId,
            'division_id' => $this->otherDivision->id,
            'fullname' => 'Tono Manager',
            'username' => 'tono.mgr',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->unassignedEmployee = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Dina Tanpa Divisi',
            'username' => 'dina.none',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_migration_remaps_legacy_master_statuses_safely_and_is_idempotent(): void
    {
        $statusMigration = require database_path('migrations/2026_12_03_100000_update_create_konten_master_statuses.php');
        $renameMigration = require database_path('migrations/2026_12_10_110000_rename_creative_status_to_production_status_on_contents_table.php');
        // The status migration predates the production_status rename, so it runs against the creative_status column.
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

        // Roll back to legacy master options first.
        $migration->down();

        $this->assertSame('Belum diedit', DB::table('options')->where('id', 'creative:1')->value('label'));
        $this->assertSame('Done', DB::table('options')->where('id', 'creative:2')->value('label'));
        $this->assertSame('Belum take', DB::table('options')->where('id', 'talent:1')->value('label'));
        $this->assertSame('Done', DB::table('options')->where('id', 'talent:2')->value('label'));
        $this->assertSame('Tidak perlu', DB::table('options')->where('id', 'talent:3')->value('label'));

        $c1 = Content::factory()->create([
            'production_status' => 'creative:1',
            'talent_status' => 'talent:1',
        ]);
        $c2 = Content::factory()->create([
            'production_status' => 'creative:2',
            'talent_status' => 'talent:2',
        ]);
        $c3 = Content::factory()->create([
            'production_status' => 'creative:2',
            'talent_status' => 'talent:3',
        ]);

        // Run up() against legacy options + legacy contents.
        $migration->up();

        $this->assertSame('creative:1', $c1->fresh()->production_status);
        $this->assertSame('talent:1', $c1->fresh()->talent_status);

        $this->assertSame('creative:6', $c2->fresh()->production_status);
        $this->assertSame('talent:4', $c2->fresh()->talent_status);

        $this->assertSame('creative:6', $c3->fresh()->production_status);
        $this->assertNull($c3->fresh()->talent_status);

        $this->assertSame(
            ['Script', 'Shooting', 'Editing', 'QC', 'Revision', 'Ready', 'Posted'],
            DB::table('options')->where('key', 'creative')->orderBy('sort')->pluck('label')->all(),
        );
        $this->assertSame(
            ['Menunggu', 'Dijadwalkan', 'Berjalan', 'Selesai', 'Tidak Diperlukan'],
            DB::table('options')->where('key', 'talent')->orderBy('sort')->pluck('label')->all(),
        );

        // Create content with new creative:2 (Shooting), talent:2 (Dijadwalkan), talent:3 (Berjalan) and re-run up().
        $cNew1 = Content::factory()->create([
            'production_status' => 'creative:2',
            'talent_status' => 'talent:2',
        ]);
        $cNew2 = Content::factory()->create([
            'production_status' => 'creative:3',
            'talent_status' => 'talent:3',
        ]);

        $migration->up();

        $this->assertSame('creative:2', $cNew1->fresh()->production_status);
        $this->assertSame('talent:2', $cNew1->fresh()->talent_status);
        $this->assertSame('creative:3', $cNew2->fresh()->production_status);
        $this->assertSame('talent:3', $cNew2->fresh()->talent_status);

        // Verify rollback down() remaps without overwriting newly mapped target IDs:
        // Shooting/Editing/QC/Revision -> creative:1 (Belum diedit), Ready/Posted -> creative:2 (Done),
        // Dijadwalkan/Berjalan -> talent:1 (Belum take), Selesai -> talent:2 (Done), Tidak Diperlukan -> talent:3 (Tidak perlu).
        $cUpload = Content::factory()->create(['production_status' => 'creative:6', 'talent_status' => 'talent:4']);
        $cTayang = Content::factory()->create(['production_status' => 'creative:7', 'talent_status' => 'talent:5']);

        $migration->down();

        $this->assertSame('creative:1', $cNew1->fresh()->production_status);
        $this->assertSame('talent:1', $cNew1->fresh()->talent_status);
        $this->assertSame('creative:1', $cNew2->fresh()->production_status);
        $this->assertSame('talent:1', $cNew2->fresh()->talent_status);
        $this->assertSame('creative:2', $cUpload->fresh()->production_status);
        $this->assertSame('talent:2', $cUpload->fresh()->talent_status);
        $this->assertSame('creative:2', $cTayang->fresh()->production_status);
        $this->assertSame('talent:3', $cTayang->fresh()->talent_status);
    }

    public function test_guest_receives_401_and_missing_content_returns_404(): void
    {
        $content = Content::factory()->create();

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:2'])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/talent-status", ['talent_status' => 'talent:2'])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->actingAs($this->employee);

        $this->patchJson('/api/creative-desk/contents/999999/production-status', ['production_status' => 'creative:2'])
            ->assertNotFound();

        $this->patchJson('/api/creative-desk/contents/999999/talent-status', ['talent_status' => 'talent:2'])
            ->assertNotFound();
    }

    public function test_leaving_script_stage_sets_script_ready_at_once_and_returning_clears_it(): void
    {
        $content = Content::factory()->create([
            'production_status' => 'creative:1',
            'pic_account_id' => $this->creativePic->id,
            'script_ready_at' => null,
        ]);
        $url = "/api/creative-desk/contents/{$content->id}/production-status";

        $this->travelTo(CarbonImmutable::create(2026, 12, 8, 9, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->creativePic)->patchJson($url, ['production_status' => 'creative:2'])->assertOk();
        $first = $content->fresh()->script_ready_at;
        $this->assertNotNull($first);

        // Moving between later stages keeps the first timestamp.
        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 9, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->creativePic)->patchJson($url, ['production_status' => 'creative:3'])->assertOk();
        $this->assertTrue($first->equalTo($content->fresh()->script_ready_at));

        // Returning to Script clears it.
        $this->actingAs($this->creativePic)->patchJson($url, ['production_status' => 'creative:1'])->assertOk();
        $this->assertNull($content->fresh()->script_ready_at);
    }

    public function test_production_status_allows_free_transitions_logs_history_and_skips_noop(): void
    {
        $content = Content::factory()->create([
            'production_status' => 'creative:1',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'pic_account_id' => $this->creativePic->id,
            'upload_date' => '2026-12-15',
        ]);

        // Creative division updates Script -> QC freely without altering unrelated fields.
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4')
            ->assertJsonPath('data.production_status_option.label', 'QC')
            ->assertJsonPath('data.production_done_at', null)
            ->assertJsonPath('data.talent_status', 'talent:1')
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonCount(1, 'data.production_status_history')
            ->assertJsonPath('data.production_status_history.0.field', 'production_status')
            ->assertJsonPath('data.production_status_history.0.from_value', 'creative:1')
            ->assertJsonPath('data.production_status_history.0.to_value', 'creative:4')
            ->assertJsonPath('data.production_status_history.0.user_id', $this->creativePic->id)
            ->assertJsonPath('data.production_status_history.0.actor_fullname', 'Dimas Creative');

        // Sending the same status is a no-op and does not add a duplicate event.
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.production_status_history');

        $this->assertSame(1, ContentEvent::where('content_id', $content->id)->where('field', 'production_status')->count());

        // Marketing transitions QC -> Revision.
        $this->travel(5)->minutes();
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:5')
            ->assertJsonPath('data.production_status_option.label', 'Revision')
            ->assertJsonCount(2, 'data.production_status_history')
            ->assertJsonPath('data.production_status_history.0.from_value', 'creative:4')
            ->assertJsonPath('data.production_status_history.0.to_value', 'creative:5')
            ->assertJsonPath('data.production_status_history.0.user_id', $this->marketing->id);

        // assignment_history and deadline_history remain isolated.
        $workflow = $this->actingAs($this->employee)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->json('data');

        $this->assertSame([], $workflow['assignment_history']);
        $this->assertSame([], $workflow['deadline_history']);
        $this->assertCount(2, $workflow['production_status_history']);
    }

    public function test_production_done_at_lifecycle_and_creative_kpi_realization(): void
    {
        $content = Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:1',
            'production_done_at' => null,
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ]);

        // Move to Editing: production_done_at stays null, not counted in Creative KPI.
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:3',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null);

        $kpiBefore = $this->actingAs($this->creativePic)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePic->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $kpiBefore);

        // Move to Ready (creative:6): sets production_done_at, still does NOT grant KPI credit yet.
        $uploadAt = CarbonImmutable::create(2026, 12, 3, 11, 30, 0, 'Asia/Jakarta');
        $this->travelTo($uploadAt);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $uploadAt->toIso8601String())
            ->assertJsonMissingPath('data.credited_account_id');

        $kpiAtReady = $this->actingAs($this->creativePic)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePic->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $kpiAtReady);

        // Move from Ready (creative:6) to Posted (creative:7): preserves original production_done_at and grants KPI credit.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 15, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $uploadAt->toIso8601String())
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id);

        $kpiAtPosted = $this->actingAs($this->creativePic)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePic->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertCount(1, $kpiAtPosted);
        $this->assertSame('creative', $kpiAtPosted[0]['kpi_type']);
        $this->assertSame(1, $kpiAtPosted[0]['realization']);

        // Move back to Revision (creative:5): clears production_done_at and revokes Creative KPI credit.
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null)
            ->assertJsonMissingPath('data.credited_account_id');

        $this->assertNull($content->fresh()->production_done_at);

        $kpiAfterRevert = $this->actingAs($this->creativePic)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePic->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $kpiAfterRevert);
    }

    public function test_production_done_at_full_lifecycle_events_and_archived_protection(): void
    {
        // (a) Revision (creative:5) -> Ready (creative:6): sets production_done_at.
        $content = Content::factory()->create([
            'production_status' => 'creative:5',
            'production_done_at' => null,
        ]);

        $t1 = CarbonImmutable::create(2026, 12, 3, 11, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t1);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t1->toIso8601String());

        // (b) Ready (creative:6) -> Posted (creative:7): preserves t1.
        $t2 = CarbonImmutable::create(2026, 12, 4, 12, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t2);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t1->toIso8601String());

        // (c) Posted (creative:7) -> Revision (creative:5): clears production_done_at to null.
        $t3 = CarbonImmutable::create(2026, 12, 4, 15, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t3);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:5'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null);
        $this->assertNull($content->fresh()->production_done_at);

        // (d) Revision (creative:5) -> Ready (creative:6) again: sets new timestamp t4 distinct from t1.
        $t4 = CarbonImmutable::create(2026, 12, 5, 9, 30, 0, 'Asia/Jakarta');
        $this->travelTo($t4);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());
        $this->assertNotSame($t1->toIso8601String(), $t4->toIso8601String());

        // (f) Posted (creative:7) -> Ready (creative:6): preserves existing production_done_at t4.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 14, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());

        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 16, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());

        // (e) Direct Editing (creative:3) -> Posted (creative:7) when null: sets fallback timestamp t6.
        $directContent = Content::factory()->create([
            'production_status' => 'creative:3',
            'production_done_at' => null,
        ]);
        $t6 = CarbonImmutable::create(2026, 12, 6, 10, 15, 0, 'Asia/Jakarta');
        $this->travelTo($t6);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$directContent->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-06',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t6->toIso8601String());

        // (g) Verify every status change recorded a production_status event with accurate from/to values.
        $events = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'production_status')
            ->orderBy('id')
            ->get(['from_value', 'to_value'])
            ->map(fn (ContentEvent $e): string => "{$e->from_value}->{$e->to_value}")
            ->all();

        $this->assertSame([
            'creative:5->creative:6',
            'creative:6->creative:7',
            'creative:7->creative:5',
            'creative:5->creative:6',
            'creative:6->creative:7',
            'creative:7->creative:6',
        ], $events);

        $directEvents = ContentEvent::query()
            ->where('content_id', $directContent->id)
            ->where('field', 'production_status')
            ->get();
        $this->assertCount(1, $directEvents);
        $this->assertSame('creative:3', $directEvents->first()->from_value);
        $this->assertSame('creative:7', $directEvents->first()->to_value);

        // (g) Archive protection check runs before permission, and Marketing gets 422 on archived content too.
        $archivedAt = '2026-12-03 10:00:00';
        $archived = Content::factory()->archived()->create([
            'production_status' => 'creative:6',
            'production_done_at' => $archivedAt,
        ]);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$archived->id}/production-status", ['production_status' => 'creative:5'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame($archivedAt, $archived->fresh()->production_done_at?->format('Y-m-d H:i:s'));
        $this->assertSame(0, ContentEvent::where('content_id', $archived->id)->count());
    }

    public function test_production_status_rejects_invalid_archived_and_wrong_key_options(): void
    {
        Option::factory()->archived()->create([
            'id' => 'creative:archived',
            'key' => 'creative',
            'label' => 'Arsip Status',
            'semantic' => 'Arsip',
            'sort' => 99,
        ]);

        $content = Content::factory()->create(['production_status' => 'creative:1']);
        $archivedContent = Content::factory()->archived()->create(['production_status' => 'creative:1']);

        $this->actingAs($this->employee);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'talent:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        $this->patchJson("/api/creative-desk/contents/{$archivedContent->id}/production-status", ['production_status' => 'creative:2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('creative:1', $archivedContent->fresh()->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $archivedContent->id)->count());
    }

    public function test_talent_status_updates_on_video_clears_with_explicit_null_and_stays_isolated_from_talent_name(): void
    {
        $video = Content::factory()->create([
            'type' => 'Video',
            'talent_status' => null,
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
        ]);

        $this->actingAs($this->employee);

        foreach ([
            'talent:1' => 'Menunggu',
            'talent:2' => 'Dijadwalkan',
            'talent:3' => 'Berjalan',
            'talent:4' => 'Selesai',
            'talent:5' => 'Tidak Diperlukan',
        ] as $optionId => $expectedLabel) {
            $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [
                'talent_status' => $optionId,
            ])
                ->assertOk()
                ->assertJsonPath('data.talent_status', $optionId)
                ->assertJsonPath('data.talent_status_option.label', $expectedLabel)
                ->assertJsonPath('data.talent_name', 'talentName:1')
                ->assertJsonPath('data.production_status', 'creative:1');
        }

        // Updating talent_name via PATCH /talent must not touch talent_status.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent", [
            'talent_name' => 'talentName:2',
        ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', 'talentName:2')
            ->assertJsonPath('data.talent_status', 'talent:5');

        // Clearing talent_status via explicit JSON null works and leaves talent_name intact.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [
            'talent_status' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.talent_status_option', null)
            ->assertJsonPath('data.talent_name', 'talentName:2');
    }

    public function test_talent_status_rejects_archived_blank_missing_and_invalid_options(): void
    {
        Option::factory()->archived()->create([
            'id' => 'talent:archived',
            'key' => 'talent',
            'label' => 'Arsip Take',
            'semantic' => 'Arsip',
            'sort' => 99,
        ]);

        $video = Content::factory()->create(['type' => 'Video', 'talent_status' => 'talent:1']);
        $carousel = Content::factory()->create(['type' => 'Carousel', 'talent_status' => null]);
        $singlepost = Content::factory()->create(['type' => 'Singlepost', 'talent_status' => null]);
        $archivedVideo = Content::factory()->archived()->create(['type' => 'Video', 'talent_status' => 'talent:1']);

        $this->actingAs($this->employee);

        // Status Talent applies to every content type: Carousel and Singlepost can be set and cleared.
        $this->patchJson("/api/creative-desk/contents/{$carousel->id}/talent-status", ['talent_status' => 'talent:1'])
            ->assertOk()
            ->assertJsonPath('data.talent_status', 'talent:1');
        $this->assertSame('talent:1', $carousel->fresh()->talent_status);

        $this->patchJson("/api/creative-desk/contents/{$carousel->id}/talent-status", ['talent_status' => null])
            ->assertOk()
            ->assertJsonPath('data.talent_status', null);
        $this->assertNull($carousel->fresh()->talent_status);

        $this->patchJson("/api/creative-desk/contents/{$singlepost->id}/talent-status", ['talent_status' => 'talent:2'])
            ->assertOk();
        $this->assertSame('talent:2', $singlepost->fresh()->talent_status);

        // Missing field, blank, whitespace rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        // Wrong key, archived option, nonexistent option rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'creative:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talentName:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talent:archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talent:999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        // Archived content rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$archivedVideo->id}/talent-status", ['talent_status' => 'talent:2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('talent:1', $video->fresh()->talent_status);
        $this->assertSame('talent:1', $archivedVideo->fresh()->talent_status);
    }

    public function test_production_queue_reflects_status_updates_and_excludes_tayang(): void
    {
        $content = Content::factory()->create([
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:1',
            'published_date' => null,
        ]);

        $this->actingAs($this->creativePic);

        // Starts in Script.
        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.groups.0.count', 1);

        // Move to Shooting -> enters Editing bucket.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => 'creative:2'])
            ->assertOk();

        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.groups.1.count', 1);

        // Move to Posted (as Marketing) -> excluded from production queue entirely.
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-03',
            ])
            ->assertOk();

        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 0);
    }

    public function test_posted_requires_valid_non_future_wib_published_date_and_forbids_it_on_non_posted(): void
    {
        $content = Content::factory()->create([
            'production_status' => 'creative:6',
            'published_date' => null,
            'published_by' => null,
        ]);

        $this->actingAs($this->marketing);

        // (a) Target Posted without published_date -> 422, status unchanged, no events.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->assertSame('creative:6', $content->fresh()->production_status);
        $this->assertNull($content->fresh()->published_date);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());

        // (b) Target Posted with tomorrow WIB -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-12-04',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (k) Wrong date format (07-12-2026 and invalid calendar date) -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '07-12-2026',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-02-30',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (f) Non-Posted target with published_date -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:5',
            'published_date' => '2026-12-03',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:6',
            'published_date' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (d) Midnight boundary in WIB: 2026-12-07 23:30 WIB (= 2026-12-07 16:30 UTC).
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 23, 30, 0, 'Asia/Jakarta'));

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-12-08',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-12-07',
        ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07');

        // (e) Past date -> 200 OK.
        $pastContent = Content::factory()->create(['production_status' => 'creative:6']);
        $this->patchJson("/api/creative-desk/contents/{$pastContent->id}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-11-15',
        ])
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-11-15');
    }

    public function test_posted_saves_published_date_actor_history_corrections_and_preserves_on_revert(): void
    {
        $content = Content::factory()->create([
            'production_status' => 'creative:6',
            'published_date' => null,
            'published_by' => null,
        ]);

        // (c) & (n) Ready -> Posted with today WIB saves published_date, published_by, and both events + resource fields.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->marketing->id)
            ->assertJsonPath('data.published_by.fullname', 'Nadia Marketing')
            ->assertJsonCount(1, 'data.production_status_history')
            ->assertJsonCount(1, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.field', 'published_date')
            ->assertJsonPath('data.published_date_history.0.from_value', null)
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-07')
            ->assertJsonPath('data.published_date_history.0.user_id', $this->marketing->id)
            ->assertJsonPath('data.published_date_history.0.actor_fullname', 'Nadia Marketing');

        $this->assertSame($this->marketing->id, $content->fresh()->published_by);

        // (g) Posted -> Revision preserves published_date and published_by.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 11, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:5')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->marketing->id)
            ->assertJsonCount(2, 'data.production_status_history')
            ->assertJsonCount(1, 'data.published_date_history');

        // (h) Revision -> Posted with same old date (confirmation): status event logged, NO new published_date event.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 12, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->marketing->id)
            ->assertJsonCount(3, 'data.production_status_history')
            ->assertJsonCount(1, 'data.published_date_history');

        // Back to Revision, then (i) Revision -> Posted with new date: updates published_date, published_by, logs event.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 13, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk();

        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 14, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-06',
            ])
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-12-06')
            ->assertJsonPath('data.published_by.id', $this->admin->id)
            ->assertJsonCount(5, 'data.production_status_history')
            ->assertJsonCount(2, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-07')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-06');

        // (j) Already Posted, send creative:7 with corrected date -> updates date & published_by, logs published_date only (NO production_status event).
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 15, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-05')
            ->assertJsonPath('data.published_by.id', $this->marketing->id)
            ->assertJsonCount(5, 'data.production_status_history')
            ->assertJsonCount(3, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-06')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-05');

        // Sending same status and same date while Posted is a pure no-op.
        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.published_by.id', $this->marketing->id)
            ->assertJsonCount(5, 'data.production_status_history')
            ->assertJsonCount(3, 'data.published_date_history');
    }

    public function test_posted_rejects_archived_content_and_rolls_back_atomically_on_event_failure(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        // (l) Archived content returns 422 and keeps published_date intact.
        $archived = Content::factory()->archived()->create([
            'production_status' => 'creative:6',
            'published_date' => '2026-12-01',
            'published_by' => $this->marketing->id,
        ]);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$archived->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('creative:6', $archived->fresh()->production_status);
        $this->assertSame('2026-12-01', $archived->fresh()->published_date?->toDateString());
        $this->assertSame(0, ContentEvent::where('content_id', $archived->id)->count());

        // (m) Atomicity: if ContentEvent insertion fails, status, production_done_at, published_date, and published_by roll back.
        $content = Content::factory()->create([
            'production_status' => 'creative:6',
            'production_done_at' => null,
            'published_date' => null,
            'published_by' => null,
        ]);

        ContentEvent::creating(function (): void {
            throw new RuntimeException('Simulated event failure');
        });

        try {
            $response = $this->actingAs($this->marketing)
                ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                    'production_status' => 'creative:7',
                    'published_date' => '2026-12-07',
                ]);

            $response->assertStatus(500);
        } finally {
            ContentEvent::flushEventListeners();
        }

        $fresh = $content->fresh();
        $this->assertSame('creative:6', $fresh->production_status);
        $this->assertNull($fresh->production_done_at);
        $this->assertNull($fresh->published_date);
        $this->assertNull($fresh->published_by);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_creative_employee_can_update_within_production_and_resubmit_from_revision_to_qc(): void
    {
        // (a) Creative (EMP) from Editing (creative:3) -> QC (creative:4): 200.
        $content = Content::factory()->create([
            'production_status' => 'creative:3',
            'production_done_at' => null,
        ]);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');

        $this->assertSame('creative:4', $content->fresh()->production_status);

        // (c) Creative (EMP) from Revision (creative:5) -> QC (creative:4): 200.
        $revisionContent = Content::factory()->create([
            'production_status' => 'creative:5',
            'production_done_at' => null,
        ]);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$revisionContent->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');

        $this->assertSame('creative:4', $revisionContent->fresh()->production_status);
        $this->assertSame(1, ContentEvent::where('content_id', $revisionContent->id)->where('field', 'production_status')->count());
    }

    public function test_creative_cannot_assign_revision_ready_or_posted_or_edit_ready_and_posted_content(): void
    {
        // (b) Creative from QC -> Revision / Ready / Posted: each returns 403 without mutating data or events.
        $qcContent = Content::factory()->create([
            'production_status' => 'creative:4',
            'production_done_at' => null,
            'published_date' => null,
            'published_by' => null,
        ]);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$qcContent->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Revision.']);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$qcContent->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Ready.']);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$qcContent->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-03',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Posted.']);

        $freshQc = $qcContent->fresh();
        $this->assertSame('creative:4', $freshQc->production_status);
        $this->assertNull($freshQc->production_done_at);
        $this->assertNull($freshQc->published_date);
        $this->assertNull($freshQc->published_by);
        $this->assertSame(0, ContentEvent::where('content_id', $qcContent->id)->count());

        // (d) Creative modifying content currently in Ready (creative:6) or Posted (creative:7) -> 403.
        $readyContent = Content::factory()->create([
            'production_status' => 'creative:6',
            'production_done_at' => '2026-12-03 09:00:00',
        ]);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$readyContent->id}/production-status", [
                'production_status' => 'creative:3',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.']);

        $this->assertSame('creative:6', $readyContent->fresh()->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $readyContent->id)->count());

        $postedContent = Content::factory()->create([
            'production_status' => 'creative:7',
            'production_done_at' => '2026-12-03 09:00:00',
            'published_date' => '2026-12-03',
            'published_by' => $this->marketing->id,
        ]);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$postedContent->id}/production-status", [
                'production_status' => 'creative:3',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.']);

        // Creative cannot correct published_date on Posted content either.
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$postedContent->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-02',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.']);

        $this->assertSame('creative:7', $postedContent->fresh()->production_status);
        $this->assertSame('2026-12-03', $postedContent->fresh()->published_date?->toDateString());
        $this->assertSame(0, ContentEvent::where('content_id', $postedContent->id)->count());
    }

    public function test_creative_supervisor_follows_creative_restrictions(): void
    {
        // (e) Supervisor Creative (SPV + CREATIVE) follows Creative rules: Editing -> QC allowed, QC -> Ready returns 403.
        $content = Content::factory()->create(['production_status' => 'creative:3']);

        $this->actingAs($this->creativeSupervisor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');

        $this->actingAs($this->creativeSupervisor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Ready.']);

        $this->assertSame('creative:4', $content->fresh()->production_status);
    }

    public function test_marketing_admin_and_other_division_manager_can_set_any_status(): void
    {
        // (f) Marketing (EMP + MARKETING) -> Revision, Ready, Posted (with published_date): 200 each.
        $content = Content::factory()->create(['production_status' => 'creative:4']);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:5');

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:6');

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-03',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-03');

        // (g) Admin without division and Manager in another division -> Posted: 200 each.
        $adminContent = Content::factory()->create(['production_status' => 'creative:3']);
        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$adminContent->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-03',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7');

        $managerContent = Content::factory()->create(['production_status' => 'creative:3']);
        $this->actingAs($this->otherManager)
            ->patchJson("/api/creative-desk/contents/{$managerContent->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-03',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7');
    }

    public function test_other_division_and_unassigned_employees_are_forbidden(): void
    {
        // (h) Other division (EMP + OPS) and unassigned (EMP + division_id=null): 403 with unchanged data/events.
        $content = Content::factory()->create(['production_status' => 'creative:1']);

        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:2',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi.']);

        $this->actingAs($this->unassignedEmployee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:2',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi.']);

        $this->assertSame('creative:1', $content->fresh()->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_archived_content_returns_422_before_authorization_and_policy_uses_semantic(): void
    {
        // (i) Archived Ready content + Creative -> 422 (assertNotArchived runs before authorization), not 403.
        $archivedReady = Content::factory()->archived()->create(['production_status' => 'creative:6']);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$archivedReady->id}/production-status", [
                'production_status' => 'creative:3',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        // (j) Authority reads options.semantic, not label: rename creative:6 label in options and verify rules still hold.
        Option::where('id', 'creative:6')->update(['label' => 'Tahap Khusus Kustom']);

        $editingContent = Content::factory()->create(['production_status' => 'creative:3']);
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$editingContent->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Ready.']);

        $readyContent = Content::factory()->create(['production_status' => 'creative:6']);
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$readyContent->id}/production-status", [
                'production_status' => 'creative:3',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.']);
    }

    public function test_ops_division_named_marketing_cannot_set_ready_status(): void
    {
        // (a) Account in OPS division with display name 'Marketing' receives 403 when setting Ready.
        $this->marketingDivision->update(['name' => 'Marketing Utama']);
        $this->otherDivision->update(['name' => 'Marketing']);

        $content = Content::factory()->create([
            'production_status' => 'creative:4',
            'production_done_at' => null,
        ]);

        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi.']);

        $this->assertSame('creative:4', $content->fresh()->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_ops_division_named_creative_cannot_set_qc_status(): void
    {
        // (b) Account in OPS division with display name 'Creative' receives 403 when setting QC.
        $this->creativeDivision->update(['name' => 'Creative Utama']);
        $this->otherDivision->update(['name' => 'Creative']);

        $content = Content::factory()->create(['production_status' => 'creative:3']);

        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi.']);

        $this->assertSame('creative:3', $content->fresh()->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_crt_division_named_marketing_remains_restricted_as_creative(): void
    {
        // (c) Account in CRT division with display name 'Marketing' is still treated as Creative: Ready -> 403, QC -> 200.
        $this->marketingDivision->update(['name' => 'Marketing Utama']);
        $this->creativeDivision->update(['name' => 'Marketing']);

        $content = Content::factory()->create(['production_status' => 'creative:3']);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak berwenang mengubah Status Produksi ke Ready.']);

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');
    }

    public function test_mkt_division_named_operasional_retains_marketing_authority(): void
    {
        // (d) Account in MKT division with display name 'Operasional' still has Marketing authority -> Ready 200.
        $this->marketingDivision->update(['name' => 'Operasional']);

        $content = Content::factory()->create(['production_status' => 'creative:4']);

        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:6');
    }

    public function test_lowercase_and_whitespace_padded_division_codes_are_recognized(): void
    {
        // (e) Padded lowercase division codes (' mkt ', ' crt ') are normalized by trim+upper.
        $this->marketingDivision->update(['code_division' => ' mkt ']);
        $this->creativeDivision->update(['code_division' => ' crt ']);

        $qcContent = Content::factory()->create(['production_status' => 'creative:4']);
        $this->actingAs($this->marketing)
            ->patchJson("/api/creative-desk/contents/{$qcContent->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:6');

        $editingContent = Content::factory()->create(['production_status' => 'creative:3']);
        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$editingContent->id}/production-status", [
                'production_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');

        $this->actingAs($this->creativePic)
            ->patchJson("/api/creative-desk/contents/{$editingContent->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertForbidden();
    }

    public function test_division_seeder_is_idempotent_with_creative_and_marketing_codes(): void
    {
        // (k) Running standalone DivisionSeeder twice keeps exact single rows for CRT and MKT.
        Account::query()->update(['division_id' => null]);
        Division::query()->delete();

        $this->seed(DivisionSeeder::class);
        $this->seed(DivisionSeeder::class);

        $this->assertSame('CRT', Division::CODE_CREATIVE);
        $this->assertSame('MKT', Division::CODE_MARKETING);
        $this->assertSame(2, Division::count());
        $this->assertSame(1, Division::where('code_division', Division::CODE_CREATIVE)->where('name', 'Creative')->count());
        $this->assertSame(1, Division::where('code_division', Division::CODE_MARKETING)->where('name', 'Marketing')->count());
    }
}
