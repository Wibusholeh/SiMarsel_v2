<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskEvidence;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $financeManager;

    private Account $staff;

    private Account $otherStaff;

    private Account $supervisor;

    private Account $financeSupervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-27 09:00:00');

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->admin = $this->account(Role::ADMIN, 'task.admin', null);
        $this->manager = $this->account(Role::MANAGER, 'mkt.manager', $this->marketing);
        $this->financeManager = $this->account(Role::MANAGER, 'fin.manager', $this->finance);
        $this->staff = $this->account(Role::EMPLOYEE, 'mkt.staff', $this->marketing);
        $this->otherStaff = $this->account(Role::EMPLOYEE, 'mkt.other', $this->marketing);
        $this->supervisor = $this->account(Role::SUPERVISOR, 'mkt.supervisor', $this->marketing);
        $this->financeSupervisor = $this->account(Role::SUPERVISOR, 'fin.supervisor', $this->finance);
    }

    // Akses

    public function test_guest_cannot_change_a_status(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->patchJson($this->url($task), $this->payload('in_progress'))->assertUnauthorized();
    }

    public function test_staff_cannot_move_a_card_they_are_not_pic_of(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->otherStaff)
            ->patchJson($this->url($task), $this->payload('in_progress'))
            ->assertForbidden();

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_manager_changes_the_status_of_a_task_of_another_division(): void
    {
        $task = $this->task(TaskStatus::Backlog);

        $this->actingAs($this->financeManager)
            ->patchJson($this->url($task), $this->payload('todo'))
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');
    }

    public function test_unknown_task_returns_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/tasks/999999/status', $this->payload('todo'))
            ->assertNotFound();
    }

    // Validasi input

    public function test_version_and_a_known_status_are_required(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), ['status' => 'archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'version' => 'Versi tugas wajib dikirim. Muat ulang detail tugas.',
                'status' => 'Status tujuan tidak valid.',
            ]);
    }

    // Matriks transisi

    public function test_manager_moves_backlog_to_todo(): void
    {
        $task = $this->task(TaskStatus::Backlog);

        $this->actingAs($this->manager)
            ->patchJson($this->url($task), $this->payload('todo'))
            ->assertOk()
            ->assertJsonPath('message', 'Status tugas berhasil diperbarui.')
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.version', 2);
    }

    public function test_pic_moves_backlog_to_todo(): void
    {
        $task = $this->task(TaskStatus::Backlog);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('todo'))
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');
    }

    public function test_freelance_pic_moves_their_task_up_to_ready_review(): void
    {
        $freelance = $this->account(Role::FREELANCE, 'freelance', null);
        $task = $this->task(TaskStatus::Backlog, pics: [$freelance]);
        $task->evidences()->create(['submitter_id' => $freelance->id, 'type' => TaskEvidence::LINK, 'url' => 'https://example.com/hasil']);

        foreach (['todo' => 1, 'in_progress' => 2, 'ready_review' => 3] as $status => $version) {
            $this->actingAs($freelance)
                ->patchJson($this->url($task), $this->payload($status, $version))
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }

        $this->actingAs($freelance)
            ->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.next_statuses', []);
    }

    public function test_backlog_task_without_pic_cannot_leave_backlog(): void
    {
        $task = $this->task(TaskStatus::Backlog, [], []);

        $this->actingAs($this->manager)
            ->patchJson($this->url($task), $this->payload('todo'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_ids' => 'Tetapkan PIC sebelum memindahkan tugas dari Back Log.']);
    }

    public function test_pic_starts_the_work(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('in_progress'))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
    }

    public function test_active_pic_without_the_change_status_permission_cannot_move_the_card(): void
    {
        $task = $this->task(TaskStatus::Todo);
        Role::where('code_role', Role::EMPLOYEE)->first()->permissions()
            ->detach(Permission::where('code', Permission::TASK_CHANGE_STATUS)->value('id'));
        $staff = $this->staff->fresh();

        $this->actingAs($staff)
            ->getJson('/api/tasks?scope=my_tasks')
            ->assertJsonPath('data.0.id', $task->id)
            ->assertJsonPath('data.0.can_change_status', false);

        $this->actingAs($staff)
            ->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.can_change_status', false)
            ->assertJsonPath('data.next_statuses', []);

        $this->actingAs($staff)
            ->patchJson($this->url($task), $this->payload('in_progress'))
            ->assertForbidden();

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_list_tells_the_board_who_may_change_the_status(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->getJson('/api/tasks?scope=my_tasks')
            ->assertJsonPath('data.0.id', $task->id)
            ->assertJsonPath('data.0.can_change_status', true);

        $this->actingAs($this->otherStaff)
            ->getJson('/api/tasks')
            ->assertJsonPath('data.0.id', $task->id)
            ->assertJsonPath('data.0.can_change_status', false);
    }

    public function test_admin_managers_and_the_division_supervisor_may_make_the_pic_steps(): void
    {
        foreach ([$this->admin, $this->financeManager, $this->supervisor] as $account) {
            $task = $this->task(TaskStatus::Backlog);
            $task->evidences()->create(['submitter_id' => $this->staff->id, 'type' => TaskEvidence::LINK, 'url' => 'https://example.com/hasil']);

            foreach (['todo' => 1, 'in_progress' => 2, 'ready_review' => 3] as $status => $version) {
                $this->actingAs($account)
                    ->patchJson($this->url($task), $this->payload($status, $version))
                    ->assertOk()
                    ->assertJsonPath('data.status', $status);
            }
        }
    }

    public function test_supervisor_of_another_division_cannot_move_the_task(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->financeSupervisor)
            ->patchJson($this->url($task), $this->payload('in_progress'))
            ->assertForbidden();

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_pic_submits_a_task_that_requires_qa_to_ready_review(): void
    {
        $task = $this->task(TaskStatus::InProgress);
        $task->evidences()->create(['submitter_id' => $this->staff->id, 'type' => TaskEvidence::LINK, 'url' => 'https://example.com/hasil']);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('done'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status' => 'Status tidak dapat diubah dari On Process ke Done. Tugas wajib melalui Ready Review dan On Review sebelum Done.',
            ]);

        $this->patchJson($this->url($task), $this->payload('ready_review'))
            ->assertOk()
            ->assertJsonPath('data.status', 'ready_review');
    }

    public function test_pic_must_submit_evidence_first_when_it_is_required(): void
    {
        $task = $this->task(TaskStatus::InProgress, ['evidence_required' => true]);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('ready_review'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Unggah evidence terlebih dahulu sebelum mengubah status ke Ready Review.']);

        $task->evidences()->create([
            'submitter_id' => $this->staff->id,
            'type' => TaskEvidence::LINK,
            'url' => 'https://example.com/hasil',
        ]);

        $this->patchJson($this->url($task), $this->payload('ready_review'))
            ->assertOk()
            ->assertJsonPath('data.status', 'ready_review');
    }

    public function test_review_is_started_by_admin_managers_or_the_division_supervisor_only(): void
    {
        $task = $this->task(TaskStatus::ReadyReview);

        $this->actingAs($this->financeSupervisor)
            ->patchJson($this->url($task), $this->payload('on_review'))
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('on_review'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status' => 'Hanya Admin, Manajer, atau Supervisor divisi yang dapat mengubah status dari Ready Review ke On Review.',
            ]);

        $this->actingAs($this->manager)
            ->patchJson($this->url($task), $this->payload('on_review'))
            ->assertOk()
            ->assertJsonPath('data.status', 'on_review');

    }

    public function test_review_decisions_are_not_made_through_a_status_change(): void
    {
        foreach (['done', 'todo'] as $status) {
            $task = $this->task(TaskStatus::OnReview);

            $this->actingAs($this->manager)
                ->patchJson($this->url($task), $this->payload($status))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status' => 'Keputusan review diberikan melalui Approve atau Request Revision.']);

            $this->assertSame(TaskStatus::OnReview, $task->fresh()->status);
        }
    }

    public function test_pic_cannot_start_or_decide_the_review(): void
    {
        $task = $this->task(TaskStatus::OnReview);

        foreach (['done', 'todo'] as $status) {
            $this->actingAs($this->staff)
                ->patchJson($this->url($task), $this->payload($status))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
        }

        $this->assertSame(TaskStatus::OnReview, $task->fresh()->status);
    }

    public function test_moves_outside_the_matrix_are_rejected(): void
    {
        $cases = [
            [TaskStatus::Backlog, 'in_progress', $this->manager],
            [TaskStatus::Todo, 'backlog', $this->manager],
            [TaskStatus::Todo, 'done', $this->staff],
            [TaskStatus::InProgress, 'todo', $this->staff],
            [TaskStatus::ReadyReview, 'done', $this->manager],
            [TaskStatus::ReadyReview, 'in_progress', $this->staff],
            [TaskStatus::OnReview, 'in_progress', $this->manager],
            [TaskStatus::InProgress, 'on_review', $this->manager],
            [TaskStatus::Done, 'in_progress', $this->admin],
        ];

        foreach ($cases as [$from, $to, $account]) {
            $task = $this->task($from);

            $this->actingAs($account)
                ->patchJson($this->url($task), $this->payload($to))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status' => "Status tidak dapat diubah dari {$from->label()} ke ".TaskStatus::from($to)->label().'.']);

            $this->assertSame($from, $task->fresh()->status);
        }
    }

    public function test_moving_to_the_current_status_is_rejected(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('todo'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Tugas sudah berstatus To Do.']);
    }

    // Sinkronisasi data

    public function test_status_change_is_recorded_in_history(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('in_progress'))
            ->assertOk()
            ->assertJsonPath('data.history.0.action', TaskActivity::STATUS_CHANGED)
            ->assertJsonPath('data.history.0.actor', ['id' => $this->staff->id, 'fullname' => 'mkt.staff'])
            ->assertJsonPath('data.history.0.changes', ['status' => ['old' => 'todo', 'new' => 'in_progress']]);

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress', 'version' => 2]);
    }

    public function test_change_based_on_an_outdated_version_is_rejected(): void
    {
        $task = $this->task(TaskStatus::Todo);
        $task->forceFill(['version' => 3])->save();

        $this->actingAs($this->staff)
            ->patchJson($this->url($task), $this->payload('in_progress', 2))
            ->assertConflict()
            ->assertJsonPath('current_version', 3);

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
        $this->assertDatabaseCount('task_activities', 0);
    }

    public function test_board_and_table_show_the_new_status_and_counts(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)->patchJson($this->url($task), $this->payload('in_progress'))->assertOk();

        $this->actingAs($this->manager)
            ->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'in_progress')
            ->assertJsonPath('meta.status_counts.todo', 0)
            ->assertJsonPath('meta.status_counts.in_progress', 1);
    }

    // Opsi status di detail

    public function test_detail_lists_only_the_moves_the_account_may_make(): void
    {
        $task = $this->task(TaskStatus::Todo);

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.next_statuses', [['value' => 'in_progress', 'label' => 'On Process']]);

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.next_statuses', [['value' => 'in_progress', 'label' => 'On Process']]);

        $readyReview = $this->task(TaskStatus::ReadyReview);

        $this->actingAs($this->staff)
            ->getJson("/api/tasks/{$readyReview->id}")
            ->assertJsonPath('data.next_statuses', []);

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$readyReview->id}")
            ->assertJsonPath('data.next_statuses', [['value' => 'on_review', 'label' => 'On Review']]);

        $onReview = $this->task(TaskStatus::OnReview);

        $this->actingAs($this->manager)
            ->getJson("/api/tasks/{$onReview->id}")
            ->assertJsonPath('data.next_statuses', [])
            ->assertJsonPath('data.can_review', true);
    }

    /**
     * @return array{version: int, status: string}
     */
    private function payload(string $status, int $version = 1): array
    {
        return ['version' => $version, 'status' => $status];
    }

    private function url(Task $task): string
    {
        return "/api/tasks/{$task->id}/status";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(TaskStatus $status, array $attributes = [], ?array $pics = null): Task
    {
        return Task::factory()->withPics(...($pics ?? [$this->staff]))->create([
            'division_id' => $this->marketing->id,
            'creator_id' => $this->manager->id,
            'status' => $status,
            'requires_review' => true,
            'evidence_required' => false,
            ...$attributes,
        ]);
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
