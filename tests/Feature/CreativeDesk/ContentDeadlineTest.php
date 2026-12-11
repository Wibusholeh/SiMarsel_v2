<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ContentDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private int $staffRoleId;

    private Division $marketingDivision;

    private Account $actor;

    private Account $inactiveActor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $this->staffRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $this->actor = Account::create([
            'role_id' => $this->staffRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Rina Coordinator',
            'username' => 'rina.coord',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->inactiveActor = Account::create([
            'role_id' => $this->staffRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Budi Former',
            'username' => 'budi.former',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);
    }

    public function test_unauthenticated_deadline_update_returns_401(): void
    {
        $content = Content::factory()->create(['upload_date' => null]);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
            'upload_date' => '2026-12-10',
        ])->assertStatus(401);
    }

    public function test_nonexistent_content_returns_404(): void
    {
        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/deadline', [
                'upload_date' => '2026-12-10',
            ])
            ->assertStatus(404);
    }

    public function test_initial_deadline_fill_logs_event_with_null_from_value_and_null_reason(): void
    {
        $content = Content::factory()->create(['upload_date' => null]);

        $response = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-10',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.upload_date', '2026-12-10')
            ->assertJsonCount(1, 'data.deadline_history')
            ->assertJsonPath('data.deadline_history.0.field', 'upload_date')
            ->assertJsonPath('data.deadline_history.0.from_value', null)
            ->assertJsonPath('data.deadline_history.0.to_value', '2026-12-10')
            ->assertJsonPath('data.deadline_history.0.reason', null)
            ->assertJsonPath('data.deadline_history.0.is_initial', true)
            ->assertJsonPath('data.deadline_history.0.user_id', $this->actor->id)
            ->assertJsonPath('data.deadline_history.0.actor_fullname', 'Rina Coordinator');

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'upload_date')
            ->sole();

        $this->assertNull($event->from_value);
        $this->assertSame('2026-12-10', $event->to_value);
        $this->assertNull($event->reason);
        $this->assertSame($this->actor->id, $event->user_id);
    }

    public function test_initial_deadline_fill_ignores_supplied_reason_and_stores_null(): void
    {
        $content = Content::factory()->create(['upload_date' => null]);

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-12',
                'reason' => 'Alasan yang seharusnya diabaikan saat pengisian pertama',
            ])
            ->assertOk()
            ->assertJsonPath('data.deadline_history.0.from_value', null)
            ->assertJsonPath('data.deadline_history.0.to_value', '2026-12-12')
            ->assertJsonPath('data.deadline_history.0.reason', null)
            ->assertJsonPath('data.deadline_history.0.is_initial', true);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'upload_date')
            ->sole();

        $this->assertNull($event->reason);
    }

    public function test_changing_existing_deadline_requires_trimmed_reason_and_logs_event(): void
    {
        $content = Content::factory()->create(['upload_date' => '2026-12-10']);

        $response = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-15',
                'reason' => '   Menunggu revisi audio dari talent   ',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.upload_date', '2026-12-15')
            ->assertJsonCount(1, 'data.deadline_history')
            ->assertJsonPath('data.deadline_history.0.from_value', '2026-12-10')
            ->assertJsonPath('data.deadline_history.0.to_value', '2026-12-15')
            ->assertJsonPath('data.deadline_history.0.reason', 'Menunggu revisi audio dari talent')
            ->assertJsonPath('data.deadline_history.0.is_initial', false);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'upload_date')
            ->sole();

        $this->assertSame('2026-12-10', $event->from_value);
        $this->assertSame('2026-12-15', $event->to_value);
        $this->assertSame('Menunggu revisi audio dari talent', $event->reason);
    }

    public function test_changing_existing_deadline_without_valid_reason_is_rejected_with_422(): void
    {
        $content = Content::factory()->create(['upload_date' => '2026-12-10']);

        $invalidPayloads = [
            'missing reason' => ['upload_date' => '2026-12-15'],
            'null reason' => ['upload_date' => '2026-12-15', 'reason' => null],
            'empty string' => ['upload_date' => '2026-12-15', 'reason' => ''],
            'spaces only' => ['upload_date' => '2026-12-15', 'reason' => '   '],
            'tab only' => ['upload_date' => '2026-12-15', 'reason' => "\t"],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['reason']);

            $this->assertSame('2026-12-10', $content->fresh()->upload_date->toDateString(), "Failed for: {$label}");
        }

        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_same_deadline_date_is_a_no_op_without_creating_event(): void
    {
        $content = Content::factory()->create(['upload_date' => '2026-12-10']);

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-10',
            ])
            ->assertOk()
            ->assertJsonPath('data.upload_date', '2026-12-10')
            ->assertJsonPath('data.deadline_history', []);

        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_invalid_date_format_null_and_missing_upload_date_are_rejected_with_422(): void
    {
        $content = Content::factory()->create(['upload_date' => '2026-12-10']);

        $invalidPayloads = [
            'missing upload_date' => ['reason' => 'Alasan'],
            'null upload_date' => ['upload_date' => null, 'reason' => 'Alasan'],
            'd-m-Y format' => ['upload_date' => '03-12-2026', 'reason' => 'Alasan'],
            'invalid month' => ['upload_date' => '2026-13-01', 'reason' => 'Alasan'],
            'plain text' => ['upload_date' => 'besok', 'reason' => 'Alasan'],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['upload_date']);

            $this->assertSame('2026-12-10', $content->fresh()->upload_date->toDateString(), "Failed for: {$label}");
        }

        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_deadline_update_does_not_modify_other_content_fields_or_existing_events(): void
    {
        $content = Content::factory()->create([
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-10',
            'published_date' => '2026-12-20',
            'production_status' => 'creative:1',
            'pic_account_id' => $this->actor->id,
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/existing',
        ]);

        $picEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->actor->id,
            'reason' => null,
            'at' => '2026-12-01 09:00:00',
        ]);

        $linkEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'link',
            'from_value' => null,
            'to_value' => 'https://drive.google.com/file/d/existing',
            'reason' => null,
            'at' => '2026-12-01 10:00:00',
        ]);

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-14',
                'reason' => 'Jadwal tayang diundur',
            ])
            ->assertOk();

        $fresh = $content->fresh();
        $this->assertSame('2026-12-01', $fresh->created_date->toDateString());
        $this->assertSame('2026-12-14', $fresh->upload_date->toDateString());
        $this->assertSame('2026-12-20', $fresh->published_date->toDateString());
        $this->assertSame('creative:1', $fresh->production_status);
        $this->assertSame($this->actor->id, $fresh->pic_account_id);
        $this->assertSame('talentName:1', $fresh->talent_name);
        $this->assertSame('https://drive.google.com/file/d/existing', $fresh->link);

        $this->assertDatabaseHas('events', ['id' => $picEvent->id, 'field' => 'pic_account_id']);
        $this->assertDatabaseHas('events', ['id' => $linkEvent->id, 'field' => 'link']);
    }

    public function test_archived_content_rejects_deadline_update_but_keeps_history_readable(): void
    {
        $content = Content::factory()->archived()->create(['upload_date' => '2026-12-10']);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => '2026-12-10',
            'reason' => null,
            'at' => '2026-12-01 08:00:00',
        ]);

        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-18',
                'reason' => 'Perubahan pada arsip',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Konten sudah diarsipkan dan tidak dapat diubah.')
            ->assertJsonPath('errors.content.0', 'Konten sudah diarsipkan dan tidak dapat diubah.');

        $this->assertSame('2026-12-10', $content->fresh()->upload_date->toDateString());
        $this->assertSame(1, ContentEvent::query()->where('content_id', $content->id)->count());

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', true)
            ->assertJsonPath('data.upload_date', '2026-12-10')
            ->assertJsonCount(1, 'data.deadline_history');
    }

    public function test_deadline_update_rolls_back_when_event_insert_fails(): void
    {
        $content = Content::factory()->create(['upload_date' => '2026-12-10']);

        ContentEvent::creating(function () {
            throw new RuntimeException('Simulated event insert failure');
        });

        try {
            $service = app(ContentWorkflowService::class);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Simulated event insert failure');

            $service->updateDeadline($content, '2026-12-18', 'Revisi script', $this->actor);
        } finally {
            ContentEvent::flushEventListeners();
            $this->assertSame('2026-12-10', $content->fresh()->upload_date->toDateString());
            $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
        }
    }

    public function test_workflow_endpoint_returns_ordered_deadline_history_with_inactive_actor_and_isolated_assignment_history(): void
    {
        $emptyContent = Content::factory()->create(['upload_date' => null]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$emptyContent->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.upload_date', null)
            ->assertJsonPath('data.deadline_history', [])
            ->assertJsonPath('data.assignment_history', []);

        $content = Content::factory()->create([
            'upload_date' => '2026-12-15',
            'pic_account_id' => $this->actor->id,
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->actor->id,
            'reason' => null,
            'at' => '2026-12-01 07:00:00',
        ]);

        $firstDeadlineEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->inactiveActor->id,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => '2026-12-10',
            'reason' => null,
            'at' => '2026-12-01 08:00:00',
        ]);

        $secondDeadlineEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'upload_date',
            'from_value' => '2026-12-10',
            'to_value' => '2026-12-15',
            'reason' => 'Menunggu final QC',
            'at' => '2026-12-02 09:00:00',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.upload_date', '2026-12-15')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.field', 'pic_account_id')
            ->assertJsonCount(2, 'data.deadline_history')
            ->assertJsonPath('data.deadline_history.0.id', $secondDeadlineEvent->id)
            ->assertJsonPath('data.deadline_history.0.from_value', '2026-12-10')
            ->assertJsonPath('data.deadline_history.0.to_value', '2026-12-15')
            ->assertJsonPath('data.deadline_history.0.reason', 'Menunggu final QC')
            ->assertJsonPath('data.deadline_history.0.is_initial', false)
            ->assertJsonPath('data.deadline_history.0.actor_fullname', 'Rina Coordinator')
            ->assertJsonPath('data.deadline_history.1.id', $firstDeadlineEvent->id)
            ->assertJsonPath('data.deadline_history.1.from_value', null)
            ->assertJsonPath('data.deadline_history.1.to_value', '2026-12-10')
            ->assertJsonPath('data.deadline_history.1.reason', null)
            ->assertJsonPath('data.deadline_history.1.is_initial', true)
            ->assertJsonPath('data.deadline_history.1.actor_fullname', 'Budi Former');
    }

    public function test_update_deadline_reads_previous_value_from_locked_database_row_not_stale_model(): void
    {
        $content = Content::factory()->create(['upload_date' => null]);
        $staleModel = Content::findOrFail($content->id);

        // Concurrent DB update sets upload_date after $staleModel was loaded.
        DB::table('contents')
            ->where('id', $content->id)
            ->update(['upload_date' => '2026-12-10']);

        $service = app(ContentWorkflowService::class);

        // Same date as locked DB row must be a no-op despite $staleModel holding null.
        $service->updateDeadline($staleModel, '2026-12-10', null, $this->actor);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());

        // Different date must log from_value from locked DB row ('2026-12-10'), not stale null.
        $service->updateDeadline($staleModel, '2026-12-16', 'Penyesuaian jadwal', $this->actor);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'upload_date')
            ->sole();

        $this->assertSame('2026-12-10', $event->from_value);
        $this->assertSame('2026-12-16', $event->to_value);
        $this->assertSame('Penyesuaian jadwal', $event->reason);
    }
}
