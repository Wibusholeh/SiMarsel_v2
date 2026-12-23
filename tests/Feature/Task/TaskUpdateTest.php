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
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $financeManager;

    private Account $staff;

    private Account $otherStaff;

    private Account $financeStaff;

    private TaskCategory $category;

    private TaskCategory $otherCategory;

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
        $this->financeManager = $this->account(Role::MANAGER, 'fin.manager', $this->finance);
        $this->staff = $this->account(Role::EMPLOYEE, 'mkt.staff', $this->marketing);
        $this->otherStaff = $this->account(Role::EMPLOYEE, 'mkt.other', $this->marketing);
        $this->financeStaff = $this->account(Role::EMPLOYEE, 'fin.staff', $this->finance);

        $this->category = TaskCategory::where('code', 'desain')->firstOrFail();
        $this->otherCategory = TaskCategory::where('code', 'administrasi')->firstOrFail();

        $this->task = $this->task();
    }

    // Akses

    public function test_guest_cannot_update_a_task(): void
    {
        $this->patchJson($this->url(), $this->payload(['title' => 'Baru']))->assertUnauthorized();
    }

    public function test_staff_cannot_change_the_main_information_of_their_task(): void
    {
        $this->task->forceFill(['description' => null, 'priority' => 'medium', 'platform_id' => null])->save();

        $changes = [
            ['title' => 'Baru'],
            ['description' => 'Deskripsi baru'],
            ['category_id' => $this->otherCategory->id],
            ['division_id' => $this->finance->id],
            ['platform_id' => Platform::factory()->create()->id],
            ['priority' => 'high'],
            ['start_date' => '2026-10-25'],
            ['deadline' => '2026-11-15'],
        ];

        foreach ($changes as $change) {
            $this->actingAs($this->staff)
                ->patchJson($this->url(), $this->payload([...$change, 'status' => 'in_progress']))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(array_fill_keys(array_keys($change), 'PIC hanya dapat mengubah status tugas.'));
        }

        $this->assertSame(TaskStatus::Todo, $this->task->fresh()->status);

        $this->assertSame('Desain banner promo', $this->task->fresh()->title);
        $this->assertSame(1, $this->task->fresh()->version);
        $this->assertDatabaseCount('task_activities', 0);
    }

    public function test_staff_can_update_the_status_of_their_task(): void
    {
        $this->actingAs($this->staff)
            ->patchJson($this->url(), $this->payload(['status' => 'in_progress']))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.history.0.action', 'updated')
            ->assertJsonPath('data.history.0.actor.id', $this->staff->id)
            ->assertJsonPath('data.history.0.changes', ['status' => ['old' => 'todo', 'new' => 'in_progress']]);

        $this->task->evidences()->create(['submitter_id' => $this->staff->id, 'type' => 'link', 'url' => 'https://example.com/hasil']);

        $this->patchJson($this->url(), ['version' => 2, 'status' => 'ready_review'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ready_review');
    }

    public function test_staff_may_resend_unchanged_main_information_with_a_status_change(): void
    {
        $this->actingAs($this->staff)
            ->patchJson($this->url(), $this->payload(['title' => 'Desain banner promo', 'status' => 'in_progress']))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
    }

    public function test_staff_status_changes_follow_the_workflow(): void
    {
        $this->actingAs($this->staff)
            ->patchJson($this->url(), $this->payload(['status' => 'done']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Status tidak dapat diubah dari To Do ke Done. Tugas wajib melalui Ready Review dan On Review sebelum Done.']);

        $this->task->forceFill(['status' => TaskStatus::InProgress])->save();

        $this->patchJson($this->url(), $this->payload(['status' => 'done']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Status tidak dapat diubah dari On Process ke Done. Tugas wajib melalui Ready Review dan On Review sebelum Done.']);
    }

    public function test_staff_only_moves_their_work_forward(): void
    {
        $cases = [
            [TaskStatus::Todo, 'backlog', 'Status tidak dapat diubah dari To Do ke Back Log.'],
            [TaskStatus::InProgress, 'todo', 'Status tidak dapat diubah dari On Process ke To Do.'],
        ];

        foreach ($cases as [$current, $next, $message]) {
            $this->task->forceFill(['status' => $current])->save();

            $this->actingAs($this->staff)
                ->patchJson($this->url(), $this->payload(['status' => $next]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status' => $message]);

            $this->assertSame($current, $this->task->fresh()->status);
        }
    }

    public function test_staff_cannot_update_a_task_waiting_for_or_in_review_or_done(): void
    {
        $cases = [
            [TaskStatus::ReadyReview, 'on_review'],
            [TaskStatus::ReadyReview, 'in_progress'],
            [TaskStatus::OnReview, 'done'],
            [TaskStatus::OnReview, 'todo'],
            [TaskStatus::Done, 'in_progress'],
        ];

        foreach ($cases as [$current, $next]) {
            $this->task->forceFill(['status' => $current])->save();

            $this->actingAs($this->staff)
                ->patchJson($this->url(), $this->payload(['status' => $next]))
                ->assertForbidden();

            $this->assertSame($current, $this->task->fresh()->status);
        }

        $this->assertDatabaseCount('task_activities', 0);
    }

    public function test_staff_moves_a_backlog_task_to_todo(): void
    {
        $this->task->forceFill(['status' => TaskStatus::Backlog])->save();

        $this->actingAs($this->staff)
            ->patchJson($this->url(), $this->payload(['status' => 'todo']))
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');
    }

    public function test_review_decisions_stay_with_admin_or_manager(): void
    {
        $this->task->forceFill(['status' => TaskStatus::ReadyReview])->save();

        $this->actingAs($this->manager)
            ->patchJson($this->url(), ['version' => 1, 'status' => 'on_review'])
            ->assertOk();

        $this->actingAs($this->admin)
            ->patchJson($this->url(), ['version' => 2, 'status' => 'done'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Keputusan review diberikan melalui Approve atau Request Revision.']);
    }

    public function test_staff_cannot_update_a_task_assigned_to_someone_else(): void
    {
        foreach ([$this->otherStaff, $this->financeStaff] as $account) {
            $this->actingAs($account)
                ->patchJson($this->url(), $this->payload(['status' => 'in_progress']))
                ->assertForbidden();
        }

        $this->assertSame(TaskStatus::Todo, $this->task->fresh()->status);
    }

    public function test_staff_loses_access_once_the_task_is_reassigned(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("{$this->url()}/assignment", ['version' => 1, 'pic_ids' => [$this->otherStaff->id]])
            ->assertOk();

        $this->actingAs($this->staff)
            ->patchJson($this->url(), ['version' => 2, 'status' => 'in_progress'])
            ->assertForbidden();

        $this->actingAs($this->otherStaff)
            ->patchJson($this->url(), ['version' => 2, 'status' => 'in_progress'])
            ->assertOk();
    }

    public function test_manager_updates_a_task_of_another_division_but_staff_outside_it_cannot(): void
    {
        $this->actingAs($this->financeManager)
            ->patchJson($this->url(), $this->payload(['title' => 'Baru']))
            ->assertOk()
            ->assertJsonPath('data.title', 'Baru');

        $outsider = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'division_id' => $this->finance->id,
            'fullname' => 'Fin Staff',
            'username' => 'fin.outsider',
            'password' => 'Password123!',
        ]);
        $this->actingAs($outsider)
            ->patchJson($this->url(), ['title' => 'Lagi', 'version' => $this->task->fresh()->version])
            ->assertForbidden();
    }

    public function test_updating_an_unknown_task_returns_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/tasks/999999', $this->payload(['title' => 'Baru']))
            ->assertNotFound();
    }

    public function test_manager_can_update_a_task_of_their_division(): void
    {
        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload([
                'title' => 'Desain banner promo Desember',
                'description' => 'Revisi warna.',
                'priority' => 'urgent',
                'start_date' => '2026-10-24',
                'deadline' => '2026-10-31',
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Tugas berhasil diperbarui.')
            ->assertJsonPath('data.title', 'Desain banner promo Desember')
            ->assertJsonPath('data.description', 'Revisi warna.')
            ->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.deadline', '2026-10-31')
            ->assertJsonPath('data.version', 2);
    }

    public function test_only_sent_fields_are_changed(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['priority' => 'low']))
            ->assertOk();

        $task = $this->task->fresh();
        $this->assertSame('low', $task->priority->value);
        $this->assertSame('Desain banner promo', $task->title);
        $this->assertSame([$this->staff->id], $task->pics()->pluck('accounts.id')->all());
    }

    public function test_updated_task_appears_in_the_task_list(): void
    {
        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload(['title' => 'Judul baru', 'priority' => 'high']))
            ->assertOk();

        $this->getJson('/api/tasks')
            ->assertJsonPath('data.0.title', 'Judul baru')
            ->assertJsonPath('data.0.priority', 'high')
            ->assertJsonPath('data.0.version', 2);
    }

    // Validasi field

    public function test_version_is_required(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), ['title' => 'Baru'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['version' => 'Versi tugas wajib dikirim. Muat ulang detail tugas.']);
    }

    public function test_field_values_are_validated(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload([
                'title' => '',
                'priority' => 'critical',
                'status' => 'archived',
                'category_id' => 999,
                'deadline' => '23-10-2026',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'priority', 'status', 'category_id', 'deadline']);
    }

    public function test_new_deadline_cannot_be_in_the_past_or_before_the_start_date(): void
    {
        $this->actingAs($this->admin);

        $this->patchJson($this->url(), $this->payload(['deadline' => '2026-10-22']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['deadline' => 'Deadline tidak boleh sebelum hari ini.']);

        $this->patchJson($this->url(), $this->payload(['start_date' => '2026-11-05']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['deadline' => 'Deadline tidak boleh sebelum tanggal mulai.']);
    }

    public function test_a_past_deadline_that_is_not_changed_does_not_block_the_edit(): void
    {
        $this->task->forceFill(['deadline' => '2026-10-01', 'start_date' => '2026-09-25'])->save();

        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['title' => 'Baru', 'deadline' => '2026-10-01']))
            ->assertOk();
    }

    // PIC & divisi

    public function test_the_edit_form_ignores_assignment_fields(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['pic_ids' => [], 'title' => 'Baru']))
            ->assertOk()
            ->assertJsonPath('data.pics', [['id' => $this->staff->id, 'fullname' => 'mkt.staff']]);
    }

    public function test_a_back_log_task_without_a_pic_cannot_leave_back_log_through_the_edit_form(): void
    {
        $backlog = $this->task(['status' => TaskStatus::Backlog], []);

        $this->actingAs($this->admin)
            ->patchJson("/api/tasks/{$backlog->id}", $this->payload(['status' => 'todo']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_ids' => 'Tetapkan PIC sebelum memindahkan tugas dari Back Log.']);
    }

    public function test_admin_can_move_a_task_to_another_division_and_keep_its_pics(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['division_id' => $this->finance->id]))
            ->assertOk()
            ->assertJsonPath('data.division.code_division', 'FIN')
            ->assertJsonPath('data.pics', [['id' => $this->staff->id, 'fullname' => 'mkt.staff']]);
    }

    public function test_moving_the_division_removes_it_from_the_collaborating_divisions(): void
    {
        $this->task->collaboratingDivisions()->attach($this->finance->id, ['added_by' => $this->admin->id]);

        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['division_id' => $this->finance->id]))
            ->assertOk();

        $this->assertSame(0, $this->task->collaboratingDivisions()->count());
    }

    public function test_manager_moves_a_task_to_another_division(): void
    {
        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload([
                'division_id' => $this->finance->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.division.code_division', 'FIN');

        $this->assertSame($this->finance->id, $this->task->fresh()->division_id);
    }

    public function test_resending_unchanged_values_is_allowed(): void
    {
        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload([
                'title' => 'Desain banner promo',
                'division_id' => $this->marketing->id,
                'status' => 'todo',
            ]))
            ->assertOk()
            ->assertJsonPath('data.version', 1);

        $this->assertDatabaseCount('task_activities', 0);
    }

    // Workflow status

    public function test_status_follows_the_workflow(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['status' => 'on_review']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Status tidak dapat diubah dari To Do ke On Review.']);

        $backlog = $this->task(['status' => TaskStatus::Backlog]);

        $this->patchJson("/api/tasks/{$backlog->id}", $this->payload(['status' => 'todo']))
            ->assertOk()
            ->assertJsonPath('data.status', 'todo');
    }

    public function test_admin_and_manager_may_make_the_pic_steps(): void
    {
        foreach ([$this->admin, $this->manager] as $account) {
            $task = $this->task(['status' => TaskStatus::Todo]);

            $this->actingAs($account)
                ->patchJson("/api/tasks/{$task->id}", ['version' => 1, 'status' => 'in_progress'])
                ->assertOk()
                ->assertJsonPath('data.status', 'in_progress');
        }
    }

    public function test_task_that_requires_review_cannot_skip_review(): void
    {
        $this->task->forceFill(['status' => TaskStatus::InProgress])->save();

        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['status' => 'done']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'status' => 'Status tidak dapat diubah dari On Process ke Done. Tugas wajib melalui Ready Review dan On Review sebelum Done.',
            ]);
    }

    public function test_review_decision_cannot_be_made_through_the_edit_form(): void
    {
        $task = $this->task(['status' => TaskStatus::OnReview]);

        $this->actingAs($this->manager)
            ->patchJson("/api/tasks/{$task->id}", ['version' => 1, 'status' => 'todo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Keputusan review diberikan melalui Approve atau Request Revision.']);

        $this->assertSame(TaskStatus::OnReview, $task->fresh()->status);
    }

    public function test_done_task_is_read_only(): void
    {
        $this->task->forceFill(['status' => TaskStatus::Done, 'completed_at' => now()])->save();

        foreach (['title' => 'Baru', 'status' => 'in_progress'] as $field => $value) {
            $this->actingAs($this->admin)
                ->patchJson($this->url(), $this->payload([$field => $value]))
                ->assertForbidden();
        }

        $this->getJson($this->url())
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.editable_fields', [])
            ->assertJsonPath('data.next_statuses', []);
    }

    // QA

    public function test_review_and_evidence_cannot_be_turned_off(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['requires_review' => false, 'evidence_required' => false]))
            ->assertOk()
            ->assertJsonPath('data.requires_review', true)
            ->assertJsonPath('data.evidence_required', true);
    }

    public function test_a_deactivated_category_is_kept_but_cannot_be_newly_chosen_or_cleared(): void
    {
        $this->category->update(['is_active' => false]);
        $this->otherCategory->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['category_id' => $this->category->id, 'title' => 'Judul baru']))
            ->assertOk()
            ->assertJsonPath('data.category.is_active', false);

        foreach ([[$this->otherCategory->id, 'Kategori pekerjaan tidak ditemukan.'], [null, 'Kategori pekerjaan wajib diisi.']] as [$id, $message]) {
            $this->patchJson($this->url(), ['version' => 2, 'category_id' => $id])
                ->assertJsonValidationErrors(['category_id' => $message]);
        }
    }

    public function test_lainnya_description_is_required_and_cleared_on_leaving(): void
    {
        $other = TaskCategory::where('code', TaskCategory::CODE_OTHER)->firstOrFail();

        $this->actingAs($this->admin)
            ->patchJson($this->url(), ['version' => 1, 'category_id' => $other->id])
            ->assertJsonValidationErrors(['category_other_description' => 'Keterangan jenis pekerjaan wajib diisi.']);

        $this->patchJson($this->url(), ['version' => 1, 'category_id' => $other->id, 'category_other_description' => 'Dekorasi'])
            ->assertOk()
            ->assertJsonPath('data.category_other_description', 'Dekorasi');

        $this->patchJson($this->url(), ['version' => 2, 'category_other_description' => ''])
            ->assertJsonValidationErrors('category_other_description');

        $this->patchJson($this->url(), ['version' => 2, 'category_id' => $this->category->id])
            ->assertOk()
            ->assertJsonPath('data.category_other_description', null);
    }

    // Histori

    public function test_changes_are_recorded_in_the_history(): void
    {
        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload([
                'title' => 'Judul baru',
                'start_date' => '2026-10-25',
                'deadline' => '2026-11-01',
            ]))
            ->assertOk()
            ->assertJsonPath('data.history.0.action', 'updated')
            ->assertJsonPath('data.history.0.actor.id', $this->manager->id)
            ->assertJsonPath('data.history.0.changes.title', ['old' => 'Desain banner promo', 'new' => 'Judul baru'])
            ->assertJsonPath('data.history.0.changes.start_date', ['old' => '2026-10-24', 'new' => '2026-10-25'])
            ->assertJsonPath('data.history.0.changes.deadline', ['old' => '2026-10-30', 'new' => '2026-11-01']);
    }

    public function test_creating_a_task_records_it_in_the_history(): void
    {
        $response = $this->actingAs($this->manager)
            ->postJson('/api/tasks', ['title' => 'Tugas baru', 'division_id' => $this->marketing->id, 'category_id' => $this->category->id])
            ->assertCreated();

        $this->assertDatabaseHas('task_activities', [
            'task_id' => $response->json('data.id'),
            'account_id' => $this->manager->id,
            'action' => TaskActivity::CREATED,
        ]);
    }

    // Konflik data lama

    public function test_an_edit_based_on_an_old_version_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['title' => 'Edit pertama']))
            ->assertOk();

        $this->actingAs($this->manager)
            ->patchJson($this->url(), $this->payload(['title' => 'Edit kedua']))
            ->assertConflict()
            ->assertJsonPath('message', 'Tugas telah diubah oleh pengguna lain. Muat ulang detail tugas sebelum menyimpan perubahan.')
            ->assertJsonPath('current_version', 2);

        $this->assertSame('Edit pertama', $this->task->fresh()->title);
        $this->assertDatabaseCount('task_activities', 1);
    }

    public function test_an_edit_based_on_the_latest_version_is_saved(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url(), $this->payload(['title' => 'Edit pertama']))
            ->assertOk();

        $this->patchJson($this->url(), ['version' => 2, 'title' => 'Edit kedua'])
            ->assertOk()
            ->assertJsonPath('data.version', 3);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['version' => 1, ...$overrides];
    }

    private function url(): string
    {
        return "/api/tasks/{$this->task->id}";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(array $attributes = [], ?array $pics = null): Task
    {
        return Task::factory()->withPics(...($pics ?? [$this->staff]))->create([
            'title' => 'Desain banner promo',
            'category_id' => $this->category->id,
            'division_id' => $this->marketing->id,
            'creator_id' => $this->manager->id,
            'status' => TaskStatus::Todo,
            'start_date' => '2026-10-24',
            'deadline' => '2026-10-30',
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
