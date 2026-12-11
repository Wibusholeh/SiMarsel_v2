<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentPicAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private int $staffRoleId;

    private Division $marketingDivision;

    private Division $creativeDivision;

    private Division $financeDivision;

    private Account $actor;

    private Account $marketingPic;

    private Account $creativePic;

    private Account $inactiveCreativePic;

    private Account $financeAccount;

    private Account $unassignedDivisionAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $this->staffRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->financeDivision = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actor = $this->createAccount('Rina Coordinator', 'rina.coord', $this->marketingDivision->id, true);
        $this->marketingPic = $this->createAccount('Nadia Marketing', 'nadia.mkt', $this->marketingDivision->id, true);
        $this->creativePic = $this->createAccount('Dimas Creative', 'dimas.crt', $this->creativeDivision->id, true);
        $this->inactiveCreativePic = $this->createAccount('Budi Former', 'budi.former', $this->creativeDivision->id, false);
        $this->financeAccount = $this->createAccount('Sari Finance', 'sari.fin', $this->financeDivision->id, true);
        $this->unassignedDivisionAccount = $this->createAccount('Tono NoDiv', 'tono.nodiv', null, true);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $content = Content::factory()->create();

        $this->getJson('/api/creative-desk/pic-candidates')->assertStatus(401);
        $this->getJson("/api/creative-desk/contents/{$content->id}/workflow")->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ])->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
            'talent_name' => 'talentName:1',
        ])->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
            'link' => 'https://drive.google.com/file/d/example',
        ])->assertStatus(401);
    }

    public function test_pic_candidates_returns_only_active_marketing_and_creative_accounts(): void
    {
        $response = $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/pic-candidates');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame(
            [$this->creativePic->id, $this->marketingPic->id, $this->actor->id],
            $ids,
        );
        $this->assertNotContains($this->inactiveCreativePic->id, $ids);
        $this->assertNotContains($this->financeAccount->id, $ids);
        $this->assertNotContains($this->unassignedDivisionAccount->id, $ids);

        $response->assertJsonPath('data.0.fullname', 'Dimas Creative');
        $response->assertJsonPath('data.0.division.code_division', 'CRT');
        $response->assertJsonPath('data.0.division.name', 'Creative');
    }

    public function test_pic_candidates_returns_empty_list_when_no_eligible_accounts_exist(): void
    {
        Account::query()
            ->whereIn('id', [$this->actor->id, $this->marketingPic->id, $this->creativePic->id])
            ->update(['division_id' => $this->financeDivision->id]);

        $this->actingAs($this->financeAccount)
            ->getJson('/api/creative-desk/pic-candidates')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_assign_and_reassign_pic_records_event_history_without_changing_production_status(): void
    {
        $content = Content::factory()->create(['production_status' => 'creative:1']);
        $initialPicId = (string) $content->pic_account_id;

        // (a) Creative division + Creative account -> 200, both saved, pic_account_id event written.
        $firstResponse = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePic->id,
            ]);

        $firstResponse->assertOk()
            ->assertJsonPath('data.pic_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.pic_division.code_division', 'CRT')
            ->assertJsonPath('data.pic_division.name', 'Creative')
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id)
            ->assertJsonPath('data.pic.fullname', 'Dimas Creative')
            ->assertJsonPath('data.pic.division.name', 'Creative')
            ->assertJsonPath('data.production_status', 'creative:1')
            ->assertJsonPath('data.status_label', 'Status Produksi')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.field', 'pic_account_id')
            ->assertJsonPath('data.assignment_history.0.from_value', $initialPicId)
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->creativePic->id)
            ->assertJsonPath('data.assignment_history.0.user_id', $this->actor->id);

        // Assigning the same division + PIC Produksi again is a no-op and must not duplicate history.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePic->id,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.assignment_history');

        $secondResponse = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketingDivision->id,
                'pic_account_id' => $this->marketingPic->id,
            ]);

        $secondResponse->assertOk()
            ->assertJsonPath('data.pic_division_id', $this->marketingDivision->id)
            ->assertJsonPath('data.pic_division.code_division', 'MKT')
            ->assertJsonPath('data.pic_division.name', 'Marketing')
            ->assertJsonPath('data.pic_account_id', $this->marketingPic->id)
            ->assertJsonPath('data.pic.fullname', 'Nadia Marketing')
            ->assertJsonPath('data.pic.division.name', 'Marketing')
            ->assertJsonPath('data.production_status', 'creative:1')
            ->assertJsonCount(2, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', (string) $this->creativePic->id)
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->marketingPic->id)
            ->assertJsonPath('data.assignment_history.1.from_value', $initialPicId)
            ->assertJsonPath('data.assignment_history.1.to_value', (string) $this->creativePic->id);

        $this->assertSame(
            2,
            ContentEvent::query()->where('content_id', $content->id)->where('field', 'pic_account_id')->count(),
        );
    }

    public function test_assign_pic_rejects_ineligible_accounts_missing_field_empty_string_and_nonexistent_ids(): void
    {
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ]);

        $invalidPayloads = [
            'inactive account' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => $this->inactiveCreativePic->id],
            'other division account' => ['pic_division_id' => $this->financeDivision->id, 'pic_account_id' => $this->financeAccount->id],
            'account without division' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => $this->unassignedDivisionAccount->id],
            'nonexistent account' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => 999999],
            'missing pic_account_id' => ['pic_division_id' => $this->creativeDivision->id],
            'empty string' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => ''],
            'spaces only' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => '   '],
            'tab and spaces' => ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => "\t  \n"],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/pic", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['pic_account_id']);

            $this->assertSame($this->creativePic->id, $content->fresh()->pic_account_id, "Failed for case: {$label}");
        }

        // Non-JSON (form-encoded) requests with empty or whitespace values must also be rejected.
        foreach (['', '   '] as $blankFormValue) {
            $this->actingAs($this->actor)
                ->withHeaders(['Accept' => 'application/json'])
                ->patch("/api/creative-desk/contents/{$content->id}/pic", [
                    'pic_division_id' => $this->creativeDivision->id,
                    'pic_account_id' => $blankFormValue,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['pic_account_id']);

            $this->assertSame($this->creativePic->id, $content->fresh()->pic_account_id);
        }

        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_unassign_pic_is_rejected_because_pic_and_division_are_required(): void
    {
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ]);

        foreach ([
            ['pic_division_id' => null, 'pic_account_id' => null],
            ['pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => null],
            ['pic_division_id' => null, 'pic_account_id' => $this->creativePic->id],
            [],
        ] as $payload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/pic", $payload)
                ->assertUnprocessable();
        }

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", ['pic_division_id' => null, 'pic_account_id' => null])
            ->assertJsonValidationErrors([
                'pic_division_id' => 'Divisi PIC wajib dipilih.',
                'pic_account_id' => 'PIC Produksi wajib dipilih.',
            ]);

        $fresh = $content->fresh();
        $this->assertSame($this->creativeDivision->id, $fresh->pic_division_id);
        $this->assertSame($this->creativePic->id, $fresh->pic_account_id);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_archived_content_is_read_only_for_pic_talent_and_result_link(): void
    {
        $initialLink = 'https://drive.google.com/file/d/archived-v1';
        $initialLinkAt = now()->subDay();

        $content = Content::factory()->archived()->create([
            'pic_account_id' => $this->creativePic->id,
            'talent_name' => 'talentName:1',
            'link' => $initialLink,
            'link_at' => $initialLinkAt,
            'production_status' => 'creative:1',
        ]);

        // Reading archived content workflow remains allowed.
        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', true)
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id)
            ->assertJsonPath('data.pic_label', 'Dimas Creative')
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonPath('data.link', $initialLink);

        $expectedMessage = 'Konten sudah diarsipkan dan tidak dapat diubah.';

        $mutations = [
            ['pic', ['pic_division_id' => $this->marketingDivision->id, 'pic_account_id' => $this->marketingPic->id]],
            ['talent', ['talent_name' => 'talentName:2']],
            ['result-link', ['link' => 'https://drive.google.com/file/d/archived-v2']],
        ];

        foreach ($mutations as [$endpoint, $payload]) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/{$endpoint}", $payload)
                ->assertStatus(422)
                ->assertJsonPath('message', $expectedMessage)
                ->assertJsonPath('errors.content.0', $expectedMessage);
        }

        $fresh = $content->fresh();
        $this->assertTrue($fresh->archived);
        $this->assertSame($this->creativePic->id, $fresh->pic_account_id);
        $this->assertSame('talentName:1', $fresh->talent_name);
        $this->assertSame($initialLink, $fresh->link);
        $this->assertSame($initialLinkAt->toDateTimeString(), $fresh->link_at->toDateTimeString());
        $this->assertSame('creative:1', $fresh->production_status);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_historical_inactive_pic_remains_visible_on_workflow_detail(): void
    {
        $content = Content::factory()->create([
            'pic_account_id' => $this->inactiveCreativePic->id,
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/historical',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->inactiveCreativePic->id)
            ->assertJsonPath('data.pic.fullname', 'Budi Former')
            ->assertJsonPath('data.pic.is_active', false)
            ->assertJsonPath('data.pic.division.code_division', 'CRT')
            ->assertJsonPath('data.pic.division.name', 'Creative')
            ->assertJsonPath('data.talent.id', 'talentName:1')
            ->assertJsonPath('data.talent.label', 'Talent 1')
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/historical');
    }

    public function test_workflow_detail_handles_empty_talent_link_and_history(): void
    {
        $content = Content::factory()->create([
            'talent_name' => null,
            'link' => null,
            'link_at' => null,
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', false)
            ->assertJsonPath('data.talent_name', null)
            ->assertJsonPath('data.talent', null)
            ->assertJsonPath('data.link', null)
            ->assertJsonPath('data.link_at', null)
            ->assertJsonPath('data.assignment_history', []);
    }

    public function test_update_talent_accepts_only_active_talent_name_options_or_null_not_accounts(): void
    {
        $archivedTalent = Option::factory()->archived()->create([
            'id' => 'talentName:99',
            'key' => 'talentName',
            'label' => 'Archived Talent',
        ]);

        $content = Content::factory()->create([
            'pic_account_id' => $this->creativePic->id,
            'production_status' => 'creative:1',
            'talent_name' => null,
        ]);

        // Valid talent option succeeds without touching pic or production_status.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                'talent_name' => 'talentName:1',
            ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonPath('data.talent.label', 'Talent 1')
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id)
            ->assertJsonPath('data.production_status', 'creative:1');

        // Clearing talent to null is allowed.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                'talent_name' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', null)
            ->assertJsonPath('data.talent', null);

        // Account ID, non-talent option, archived talent, and unknown ID are rejected.
        foreach ([$this->creativePic->id, (string) $this->creativePic->id, 'app:1', $archivedTalent->id, 'talentName:999'] as $invalidTalent) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                    'talent_name' => $invalidTalent,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['talent_name']);
        }
    }

    public function test_update_result_link_updates_only_link_and_link_at_without_touching_other_fields(): void
    {
        $initialSheet = ['hook' => 'Intro singkat', 'shots' => 3];

        $content = Content::factory()->create([
            'title' => 'Video Promosi ASN',
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-10',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'pic_account_id' => $this->creativePic->id,
            'notes' => 'Catatan awal',
            'sheet' => $initialSheet,
            'link' => null,
            'link_at' => null,
        ]);

        $response = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
                'link' => 'https://drive.google.com/file/d/result-v1/view',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/result-v1/view')
            ->assertJsonPath('data.production_status', 'creative:1')
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id);

        $this->assertNotNull($response->json('data.link_at'));

        $fresh = $content->fresh();
        $this->assertSame('Video Promosi ASN', $fresh->title);
        $this->assertSame('app:1', $fresh->app);
        $this->assertSame('Video', $fresh->type);
        $this->assertSame('2026-12-10', $fresh->upload_date->toDateString());
        $this->assertSame('talentName:1', $fresh->talent_name);
        $this->assertSame('creative:1', $fresh->production_status);
        $this->assertSame($this->creativePic->id, $fresh->pic_account_id);
        $this->assertSame('Catatan awal', $fresh->notes);
        $this->assertSame($initialSheet, $fresh->sheet);
        $this->assertNotNull($fresh->link_at);

        $linkEvent = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'link')
            ->first();

        $this->assertNotNull($linkEvent);
        $this->assertNull($linkEvent->from_value);
        $this->assertSame('https://drive.google.com/file/d/result-v1/view', $linkEvent->to_value);
        $this->assertSame($this->actor->id, $linkEvent->user_id);

        // Invalid URLs are rejected without modifying stored link.
        foreach (['bukan-url', 'javascript:alert(1)', '   ', ''] as $invalidLink) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
                    'link' => $invalidLink,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['link']);
        }

        $this->assertSame('https://drive.google.com/file/d/result-v1/view', $content->fresh()->link);
    }

    public function test_nonexistent_content_returns_404(): void
    {
        $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/contents/999999/workflow')
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/pic', [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePic->id,
            ])
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/talent', [
                'talent_name' => 'talentName:1',
            ])
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/result-link', [
                'link' => 'https://drive.google.com/file/d/missing',
            ])
            ->assertStatus(404);
    }

    public function test_assign_pic_reads_previous_value_from_locked_database_row_not_stale_model(): void
    {
        $content = Content::factory()->create();
        $staleModel = Content::findOrFail($content->id);

        // Concurrent DB update happens after route binding loaded $staleModel.
        DB::table('contents')
            ->where('id', $content->id)
            ->update(['pic_account_id' => $this->creativePic->id, 'pic_division_id' => $this->creativeDivision->id]);

        $service = app(ContentWorkflowService::class);

        // Passing the same division + ID already stored in DB must be a no-op despite staleModel holding the old PIC.
        $service->assignPic($staleModel, $this->creativeDivision->id, $this->creativePic->id, $this->actor);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());

        // Passing a new ID must log from_value from the locked DB row, not staleModel's old PIC.
        $service->assignPic($staleModel, $this->marketingDivision->id, $this->marketingPic->id, $this->actor);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'pic_account_id')
            ->sole();

        $this->assertSame((string) $this->creativePic->id, $event->from_value);
        $this->assertSame((string) $this->marketingPic->id, $event->to_value);
    }

    public function test_rename_migration_preserves_pic_values_migrates_events_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_07_110000_rename_editor_account_id_to_pic_account_id_on_contents_table.php');

        // Roll back to pre-rename schema (editor_account_id) and seed legacy content + assignment event.
        $migration->down();

        $this->assertTrue(Schema::hasColumn('contents', 'editor_account_id'));
        $this->assertFalse(Schema::hasColumn('contents', 'pic_account_id'));

        $contentId = (int) DB::table('contents')->insertGetId([
            'title' => 'Legacy Pre-Rename Content',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-01',
            'upload_date' => null,
            'talent_status' => null,
            'talent_name' => null,
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'editor_account_id' => $this->creativePic->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventId = (int) DB::table('events')->insertGetId([
            'content_id' => $contentId,
            'user_id' => $this->actor->id,
            'field' => 'editor_account_id',
            'from_value' => null,
            'to_value' => (string) $this->creativePic->id,
            'reason' => null,
            'at' => now(),
        ]);

        // Run migration up: renames column + converts legacy event field and keeps history readable via workflow API.
        $migration->up();

        $this->assertTrue(Schema::hasColumn('contents', 'pic_account_id'));
        $this->assertFalse(Schema::hasColumn('contents', 'editor_account_id'));
        $this->assertSame($this->creativePic->id, (int) DB::table('contents')->where('id', $contentId)->value('pic_account_id'));
        $this->assertSame('pic_account_id', DB::table('events')->where('id', $eventId)->value('field'));

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$contentId}/workflow")
            ->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->creativePic->id)
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.id', $eventId)
            ->assertJsonPath('data.assignment_history.0.field', 'pic_account_id')
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->creativePic->id);

        // Rollback restores both column name/value and legacy event field.
        $migration->down();

        $this->assertTrue(Schema::hasColumn('contents', 'editor_account_id'));
        $this->assertFalse(Schema::hasColumn('contents', 'pic_account_id'));
        $this->assertSame($this->creativePic->id, (int) DB::table('contents')->where('id', $contentId)->value('editor_account_id'));
        $this->assertSame('editor_account_id', DB::table('events')->where('id', $eventId)->value('field'));

        // Re-apply up() so test database state ends on the migrated schema.
        $migration->up();
    }

    public function test_legacy_editor_routes_return_404(): void
    {
        $content = Content::factory()->create(['pic_account_id' => $this->creativePic->id]);

        $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/editor-candidates')
            ->assertNotFound();

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => $this->marketingPic->id,
            ])
            ->assertNotFound();
    }

    public function test_pic_division_validation_blocks_mismatched_null_and_ineligible_divisions(): void
    {
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ]);

        // (b) Marketing account + Creative division -> 422, no DB or event changes.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->marketingPic->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_account_id' => 'PIC Produksi harus berasal dari divisi yang dipilih.']);

        // (c) Non-null pic_account_id + null pic_division_id -> 422.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => null,
                'pic_account_id' => $this->creativePic->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_division_id' => 'Divisi PIC wajib dipilih.']);

        // (d) Ineligible division (Finance) -> 422.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->financeDivision->id,
                'pic_account_id' => $this->financeAccount->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_division_id' => 'Divisi PIC harus berasal dari divisi Marketing atau Creative.']);

        $fresh = $content->fresh();
        $this->assertSame($this->creativeDivision->id, $fresh->pic_division_id);
        $this->assertSame($this->creativePic->id, $fresh->pic_account_id);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_pic_payload_rejects_blank_and_form_encoded_empty_values(): void
    {
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePic->id,
        ]);

        foreach ([
            ['pic_account_id' => $this->creativePic->id],
            ['pic_division_id' => '', 'pic_account_id' => $this->creativePic->id],
            ['pic_division_id' => '   ', 'pic_account_id' => $this->creativePic->id],
        ] as $invalidPayload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/pic", $invalidPayload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['pic_division_id']);
        }

        $this->actingAs($this->actor)
            ->withHeaders(['Accept' => 'application/json'])
            ->patch("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => '',
                'pic_account_id' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_division_id', 'pic_account_id']);

        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_pic_candidates_filters_by_optional_division_id_and_rejects_ineligible_division(): void
    {
        // (i) ?division_id=<Creative> -> only active Creative accounts.
        $creativeResponse = $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/pic-candidates?division_id='.$this->creativeDivision->id)
            ->assertOk();

        $creativeIds = collect($creativeResponse->json('data'))->pluck('id')->all();
        $this->assertSame([$this->creativePic->id], $creativeIds);
        $this->assertNotContains($this->marketingPic->id, $creativeIds);
        $this->assertNotContains($this->inactiveCreativePic->id, $creativeIds);

        // Without division_id -> returns both Creative and Marketing active accounts.
        $allResponse = $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/pic-candidates')
            ->assertOk();

        $allIds = collect($allResponse->json('data'))->pluck('id')->all();
        $this->assertSame([$this->creativePic->id, $this->marketingPic->id, $this->actor->id], $allIds);

        // Non-Creative/Marketing or unknown division_id -> 422.
        $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/pic-candidates?division_id='.$this->financeDivision->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_id' => 'Divisi PIC harus berasal dari divisi Marketing atau Creative.']);

        $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/pic-candidates?division_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_id' => 'Divisi PIC tidak ditemukan.']);
    }

    public function test_pic_division_migration_keeps_legacy_rows_null_and_rolls_back_cleanly(): void
    {
        // (k) Legacy rows stay NULL when pic_division_id migration runs; down() drops FK, index, and column.
        $migration = require database_path('migrations/2026_12_07_120000_add_pic_division_id_to_contents_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('contents', 'pic_division_id'));

        $legacyId = (int) DB::table('contents')->insertGetId([
            'title' => 'Legacy Content Before pic_division_id',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-01',
            'upload_date' => null,
            'talent_status' => null,
            'talent_name' => null,
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'pic_account_id' => $this->creativePic->id,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('contents', 'pic_division_id'));
        $this->assertNull(DB::table('contents')->where('id', $legacyId)->value('pic_division_id'));
    }

    public function test_workflow_resource_exposes_pic_division_id_and_pic_division(): void
    {
        // (l) ContentWorkflowResource exposes pic_division_id / pic_division.
        $withDivision = Content::factory()->create([
            'pic_division_id' => $this->marketingDivision->id,
            'pic_account_id' => $this->marketingPic->id,
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$withDivision->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.pic_division_id', $this->marketingDivision->id)
            ->assertJsonPath('data.pic_division', [
                'id' => $this->marketingDivision->id,
                'code_division' => 'MKT',
                'name' => 'Marketing',
            ])
            ->assertJsonPath('data.pic_account_id', $this->marketingPic->id);
    }

    public function test_update_result_link_reads_previous_value_from_locked_database_row_not_stale_model(): void
    {
        $content = Content::factory()->create(['link' => null]);
        $staleModel = Content::findOrFail($content->id);

        $concurrentLink = 'https://drive.google.com/file/d/concurrent-v1';
        $nextLink = 'https://drive.google.com/file/d/concurrent-v2';

        DB::table('contents')
            ->where('id', $content->id)
            ->update(['link' => $concurrentLink]);

        $service = app(ContentWorkflowService::class);

        // Passing the same link already stored in DB must be a no-op despite staleModel holding null.
        $service->updateResultLink($staleModel, $concurrentLink, $this->actor);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());

        // Passing a different link must log from_value from the locked DB row, not staleModel's null.
        $service->updateResultLink($staleModel, $nextLink, $this->actor);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'link')
            ->sole();

        $this->assertSame($concurrentLink, $event->from_value);
        $this->assertSame($nextLink, $event->to_value);
    }

    public function test_pic_assignment_and_candidates_reject_ops_division_named_creative(): void
    {
        // (g) OPS division with display name 'Creative' is rejected (422) on both PATCH /pic and GET /pic-candidates.
        $this->creativeDivision->update(['name' => 'Creative Utama']);
        $opsNamedCreative = Division::create(['code_division' => 'OPS', 'name' => 'Creative']);
        $content = Content::factory()->create();

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $opsNamedCreative->id,
                'pic_account_id' => $this->creativePic->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_division_id']);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/pic-candidates?division_id={$opsNamedCreative->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_id']);
    }

    private function createAccount(string $fullname, string $username, ?int $divisionId, bool $isActive): Account
    {
        return Account::create([
            'role_id' => $this->staffRoleId,
            'division_id' => $divisionId,
            'fullname' => $fullname,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => $isActive,
        ]);
    }
}
