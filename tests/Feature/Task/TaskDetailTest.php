<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskCategory;
use App\Models\TaskEvidence;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskDetailTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $staff;

    private Account $otherStaff;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-23 09:00:00');

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->admin = $this->account(Role::ADMIN, 'task.admin', null);
        $this->manager = $this->account(Role::MANAGER, 'mkt.manager', $this->marketing);
        $this->staff = $this->account(Role::EMPLOYEE, 'mkt.staff', $this->marketing);
        $this->otherStaff = $this->account(Role::EMPLOYEE, 'mkt.other', $this->marketing);

        $this->task = Task::factory()->withPics($this->staff)->create([
            'title' => 'Desain banner promo',
            'description' => 'Banner untuk promo November.',
            'category_id' => TaskCategory::where('name', 'Desain')->value('id'),
            'division_id' => $this->marketing->id,
            'platform_id' => Platform::factory()->create(['slug' => 'jadiasn', 'name' => 'JADIASN'])->id,
            'creator_id' => $this->manager->id,
            'priority' => 'high',
            'status' => TaskStatus::Todo,
            'start_date' => '2026-10-24',
            'deadline' => '2026-10-30',
            'requires_review' => true,
            'evidence_required' => false,
        ]);
    }

    public function test_guest_cannot_open_a_task_detail(): void
    {
        $this->getJson("/api/tasks/{$this->task->id}")->assertUnauthorized();
    }

    public function test_detail_returns_every_field_of_the_task(): void
    {
        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->task->id)
            ->assertJsonPath('data.title', 'Desain banner promo')
            ->assertJsonPath('data.description', 'Banner untuk promo November.')
            ->assertJsonPath('data.category.name', 'Desain')
            ->assertJsonPath('data.category.code', 'desain')
            ->assertJsonPath('data.division', ['id' => $this->marketing->id, 'code_division' => 'MKT', 'name' => 'Marketing'])
            ->assertJsonPath('data.pics', [['id' => $this->staff->id, 'fullname' => 'mkt.staff']])
            ->assertJsonPath('data.platform.name', 'JADIASN')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.start_date', '2026-10-24')
            ->assertJsonPath('data.deadline', '2026-10-30')
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.requires_review', true)
            ->assertJsonPath('data.evidence', [])
            ->assertJsonPath('data.version', 1);
    }

    public function test_missing_information_is_returned_empty(): void
    {
        $task = Task::factory()->create([
            'division_id' => $this->marketing->id,
            'description' => null,
            'start_date' => null,
            'deadline' => null,
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.category', null)
            ->assertJsonPath('data.platform', null)
            ->assertJsonPath('data.pics', [])
            ->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.deadline', null)
            ->assertJsonPath('data.evidence', [])
            ->assertJsonPath('data.history', []);
    }

    public function test_detail_lists_history_newest_first_with_the_actor(): void
    {
        $this->task->activities()->create(['account_id' => $this->manager->id, 'action' => TaskActivity::CREATED]);
        $this->travel(1)->minutes();
        $this->task->activities()->create([
            'account_id' => $this->admin->id,
            'action' => TaskActivity::UPDATED,
            'changes' => ['priority' => ['old' => 'medium', 'new' => 'high']],
        ]);

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.0.action', 'updated')
            ->assertJsonPath('data.history.0.actor', ['id' => $this->admin->id, 'fullname' => 'task.admin'])
            ->assertJsonPath('data.history.0.changes.priority', ['old' => 'medium', 'new' => 'high'])
            ->assertJsonPath('data.history.1.action', 'created');
    }

    public function test_admin_and_division_manager_can_open_and_edit(): void
    {
        foreach ([$this->admin, $this->manager] as $account) {
            $this->actingAs($account)
                ->getJson("/api/tasks/{$this->task->id}")
                ->assertOk()
                ->assertJsonPath('data.can_edit', true)
                ->assertJsonPath('data.next_statuses', [['value' => 'in_progress', 'label' => 'On Process']]);
        }
    }

    public function test_admin_and_managers_may_move_a_task_to_another_division(): void
    {
        foreach ([$this->admin, $this->manager] as $account) {
            $this->actingAs($account)
                ->getJson("/api/tasks/{$this->task->id}")
                ->assertJsonPath('data.editable_fields', Task::EDITABLE_FIELDS);
        }
    }

    public function test_manager_opens_and_manages_a_task_of_another_division(): void
    {
        $task = Task::factory()->create(['division_id' => $this->finance->id]);

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.can_edit', true);
    }

    public function test_staff_can_open_their_task_and_only_change_its_status(): void
    {
        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.editable_fields', ['status'])
            ->assertJsonPath('data.next_statuses', [['value' => 'in_progress', 'label' => 'On Process']]);
    }

    public function test_staff_hands_work_in_progress_to_qa(): void
    {
        $this->task->forceFill(['status' => TaskStatus::InProgress, 'requires_review' => true])->save();

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.editable_fields', ['status'])
            ->assertJsonPath('data.next_statuses', [['value' => 'ready_review', 'label' => 'Ready Review']]);
    }

    public function test_staff_sees_their_done_task_read_only(): void
    {
        $this->task->forceFill(['status' => TaskStatus::Done, 'completed_at' => now()])->save();

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.title', $this->task->title)
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.editable_fields', [])
            ->assertJsonPath('data.next_statuses', []);

        $this->getJson('/api/tasks')
            ->assertJsonPath('data.0.id', $this->task->id)
            ->assertJsonPath('data.0.can_edit', false);
    }

    public function test_staff_sees_tasks_waiting_for_or_in_review_read_only(): void
    {
        foreach ([TaskStatus::ReadyReview, TaskStatus::OnReview] as $status) {
            $this->task->forceFill(['status' => $status, 'requires_review' => true])->save();

            $this->actingAs($this->staff)
                ->getJson("/api/tasks/{$this->task->id}")
                ->assertOk()
                ->assertJsonPath('data.can_edit', false)
                ->assertJsonPath('data.editable_fields', [])
                ->assertJsonPath('data.next_statuses', []);
        }
    }

    public function test_manager_decides_qa_and_done_task_is_read_only(): void
    {
        $this->task->forceFill(['status' => TaskStatus::OnReview, 'requires_review' => true])->save();

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_review', true)
            ->assertJsonPath('data.next_statuses', []);

        $this->task->forceFill(['status' => TaskStatus::Done])->save();

        $this->getJson("/api/tasks/{$this->task->id}")
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.editable_fields', [])
            ->assertJsonPath('data.next_statuses', []);
    }

    // Evidence

    public function test_detail_shows_the_task_evidence_newest_first(): void
    {
        $this->travelTo(now()->subHour());
        $file = $this->task->evidences()->create([
            'submitter_id' => $this->staff->id,
            'type' => TaskEvidence::FILE,
            'file_path' => "task-evidence/{$this->task->id}/banner.png",
            'file_name' => 'banner.png',
            'note' => 'Desain final',
        ]);
        $this->travelBack();
        $link = $this->task->evidences()->create([
            'submitter_id' => $this->staff->id,
            'type' => TaskEvidence::LINK,
            'url' => 'https://www.figma.com/file/banner',
        ]);

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.evidence')
            ->assertJsonPath('data.evidence.0', [
                'id' => $link->id,
                'task_id' => $this->task->id,
                'type' => 'link',
                'kind' => 'link',
                'file_name' => null,
                'mime_type' => null,
                'file_size' => null,
                'file_url' => null,
                'preview_url' => null,
                'url' => 'https://www.figma.com/file/banner',
                'note' => null,
                'submitter' => ['id' => $this->staff->id, 'fullname' => 'mkt.staff'],
                'can_delete' => true,
                'created_at' => $link->created_at->toIso8601ZuluString(),
            ])
            ->assertJsonPath('data.evidence.1.id', $file->id)
            ->assertJsonPath('data.evidence.1.type', 'file')
            ->assertJsonPath('data.evidence.1.file_name', 'banner.png')
            ->assertJsonPath('data.evidence.1.file_url', route('api.tasks.evidences.download', [$this->task->id, $file->id]))
            // Older evidence has no recorded MIME type, so it is read from the file name.
            ->assertJsonPath('data.evidence.1.kind', 'image')
            ->assertJsonPath('data.evidence.1.mime_type', 'image/png')
            ->assertJsonPath('data.evidence.1.preview_url', route('api.tasks.evidences.preview', [$this->task->id, $file->id]))
            ->assertJsonPath('data.evidence.1.note', 'Desain final');
    }

    public function test_detail_of_a_task_without_evidence_has_an_empty_list(): void
    {
        $other = Task::factory()->withPics($this->staff)->create(['division_id' => $this->marketing->id]);
        $other->evidences()->create(['type' => TaskEvidence::LINK, 'url' => 'https://example.com/bukti']);

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.evidence', []);
    }

    public function test_evidence_file_can_only_be_downloaded_by_accounts_with_access_to_the_task(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put("task-evidence/{$this->task->id}/banner.png", 'isi file');
        $evidence = $this->task->evidences()->create([
            'type' => TaskEvidence::FILE,
            'file_path' => "task-evidence/{$this->task->id}/banner.png",
            'file_name' => 'banner.png',
        ]);
        $url = "/api/tasks/{$this->task->id}/evidences/{$evidence->id}/download";

        foreach ([$this->staff, $this->manager, $this->admin] as $account) {
            $this->actingAs($account)->get($url)->assertOk()->assertDownload('banner.png');
        }

        // Global read: evidence is part of the task detail every active account may open.
        $this->actingAs($this->otherStaff)->get($url)->assertOk()->assertDownload('banner.png');
    }

    public function test_evidence_of_another_task_or_a_link_is_not_downloadable(): void
    {
        $other = Task::factory()->withPics($this->otherStaff)->create(['division_id' => $this->marketing->id]);
        $foreign = $other->evidences()->create(['type' => TaskEvidence::FILE, 'file_path' => 'x.png', 'file_name' => 'x.png']);
        $link = $this->task->evidences()->create(['type' => TaskEvidence::LINK, 'url' => 'https://example.com']);

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$this->task->id}/evidences/{$foreign->id}/download")
            ->assertNotFound();

        $this->getJson("/api/tasks/{$this->task->id}/evidences/{$link->id}/download")
            ->assertNotFound();
    }

    public function test_staff_opens_a_task_assigned_to_someone_else_read_only(): void
    {
        $this->actingAs($this->otherStaff)
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_assign', false)
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.editable_fields', [])
            ->assertJsonPath('data.next_statuses', []);

        $this->actingAs($this->otherStaff)
            ->patchJson("/api/tasks/{$this->task->id}", ['title' => 'Diubah', 'version' => $this->task->version])
            ->assertForbidden();
        $this->assertNotSame('Diubah', $this->task->fresh()->title);
    }

    public function test_unknown_task_returns_not_found(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/tasks/999999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }

    private function account(string $role, string $username, ?Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division?->id,
            'fullname' => $username,
            'username' => $username,
            'password' => 'Password123!',
        ]);
    }
}
