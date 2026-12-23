<?php

namespace Tests\Feature\Task;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Exceptions\DuplicateTaskSubmissionException;
use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Services\TaskService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCreationTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $staff;

    private Account $financeStaff;

    private TaskCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-10-23 09:00:00');

        // The duplicate guard runs on the same shared, lock-capable store as production (CACHE_STORE=database).
        config(['cache.default' => 'database']);

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->admin = $this->account(Role::ADMIN, 'task.admin', null);
        $this->manager = $this->account(Role::MANAGER, 'mkt.manager', $this->marketing);
        $this->staff = $this->account(Role::EMPLOYEE, 'mkt.staff', $this->marketing);
        $this->financeStaff = $this->account(Role::EMPLOYEE, 'fin.staff', $this->finance);

        $this->category = TaskCategory::where('code', 'desain')->firstOrFail();
    }

    // Akses

    public function test_guest_cannot_create_a_task(): void
    {
        $this->postJson('/api/tasks', $this->payload())->assertUnauthorized();
        $this->getJson('/api/tasks/create-options')->assertUnauthorized();
    }

    public function test_staff_cannot_create_a_task(): void
    {
        $this->actingAs($this->staff)->postJson('/api/tasks', $this->payload())->assertForbidden();
        $this->actingAs($this->staff)->getJson('/api/tasks/create-options')->assertForbidden();

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_manager_without_a_division_creates_tasks_for_every_division(): void
    {
        $manager = $this->account(Role::MANAGER, 'lonely.manager', null);

        $this->actingAs($manager)->postJson('/api/tasks', $this->payload())->assertCreated();
    }

    public function test_supervisor_creates_tasks_only_for_their_division_and_freelance_cannot_create(): void
    {
        $supervisor = $this->account(Role::SUPERVISOR, 'mkt.supervisor', $this->marketing);
        $freelancer = $this->account(Role::FREELANCE, 'freelancer', $this->marketing);

        $this->actingAs($supervisor)->postJson('/api/tasks', $this->payload())->assertCreated();
        $this->actingAs($supervisor)
            ->postJson('/api/tasks', $this->payload(['division_id' => $this->finance->id, 'pic_ids' => null, 'status' => 'backlog']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_id' => 'Anda hanya dapat membuat tugas untuk divisi yang Anda kelola.']);
        $this->actingAs($supervisor)->getJson('/api/tasks/meta')->assertJsonPath('data.can_create', true);
        $this->actingAs($supervisor)->getJson('/api/tasks/create-options')->assertJsonCount(1, 'data.divisions');

        $this->actingAs($freelancer)->postJson('/api/tasks', $this->payload())->assertForbidden();
        $this->actingAs($freelancer)->getJson('/api/tasks/meta')->assertJsonPath('data.can_create', false);
    }

    public function test_admin_can_create_a_task_for_any_division(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/tasks', $this->payload([
                'division_id' => $this->finance->id,
                'pic_ids' => [$this->financeStaff->id],
            ]))
            ->assertCreated()
            ->assertJsonPath('message', 'Tugas berhasil dibuat.')
            ->assertJsonPath('data.division.code_division', 'FIN')
            ->assertJsonPath('data.pics.0.id', $this->financeStaff->id);
    }

    public function test_manager_can_create_a_task_for_their_own_division(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.division.code_division', 'MKT');
    }

    public function test_manager_creates_a_task_for_another_division(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['division_id' => $this->finance->id, 'pic_ids' => [$this->financeStaff->id]]))
            ->assertCreated()
            ->assertJsonPath('data.division.code_division', 'FIN');
    }

    // Penyimpanan

    public function test_task_is_saved_with_its_relations_and_the_creator(): void
    {
        $platform = Platform::factory()->create(['slug' => 'jadiasn', 'name' => 'JADIASN']);

        $response = $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload([
                'description' => 'Banner untuk promo November.',
                'category_id' => $this->category->id,
                'platform_id' => $platform->id,
                'priority' => 'high',
                'start_date' => '2026-10-24',
                'deadline' => '2026-10-30',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Desain banner promo')
            ->assertJsonPath('data.category.name', 'Desain')
            ->assertJsonPath('data.platform.name', 'JADIASN')
            ->assertJsonPath('data.creator.id', $this->manager->id)
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.start_date', '2026-10-24')
            ->assertJsonPath('data.deadline', '2026-10-30');

        $this->assertDatabaseHas('tasks', [
            'id' => $response->json('data.id'),
            'title' => 'Desain banner promo',
            'description' => 'Banner untuk promo November.',
            'category_id' => $this->category->id,
            'division_id' => $this->marketing->id,
            'platform_id' => $platform->id,
            'creator_id' => $this->manager->id,
            'priority' => 'high',
        ]);
        $this->assertDatabaseHas('task_assignments', [
            'task_id' => $response->json('data.id'),
            'account_id' => $this->staff->id,
            'assigned_by' => $this->manager->id,
            'assigned_at' => '2026-10-23 09:00:00',
            'unassigned_at' => null,
        ]);
    }

    public function test_task_can_be_created_with_several_pics_from_different_divisions(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['status' => 'todo', 'pic_ids' => [$this->staff->id, $this->financeStaff->id]]))
            ->assertCreated()
            ->assertJsonPath('data.pics', [
                ['id' => $this->financeStaff->id, 'fullname' => 'fin.staff'],
                ['id' => $this->staff->id, 'fullname' => 'mkt.staff'],
            ]);

        $this->assertSame(2, Task::sole()->activeAssignments()->count());
    }

    public function test_creator_cannot_be_spoofed_from_the_request(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['creator_id' => $this->admin->id]))
            ->assertCreated();

        $this->assertSame($this->manager->id, Task::sole()->creator_id);
    }

    public function test_only_title_division_and_category_are_required(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', ['title' => 'Ide konten', 'division_id' => $this->marketing->id, 'category_id' => $this->category->id])
            ->assertCreated()
            ->assertJsonPath('data.status', TaskStatus::Backlog->value)
            ->assertJsonPath('data.priority', TaskPriority::Medium->value)
            ->assertJsonPath('data.pics', []);
    }

    public function test_new_task_appears_in_the_task_list(): void
    {
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();

        $this->actingAs($this->manager)
            ->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Desain banner promo')
            ->assertJsonPath('meta.status_counts.backlog', 1);
    }

    // Validasi

    public function test_title_and_division_are_required(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/tasks', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title' => 'Judul tugas wajib diisi.',
                'division_id' => 'Divisi wajib diisi.',
                'category_id' => 'Kategori pekerjaan wajib diisi.',
            ]);
    }

    public function test_unknown_division_category_and_platform_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/tasks', $this->payload([
                'division_id' => 999,
                'category_id' => 999,
                'platform_id' => 999,
                'pic_ids' => null,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'division_id' => 'Divisi tidak ditemukan.',
                'category_id' => 'Kategori pekerjaan tidak ditemukan.',
                'platform_id' => 'Platform tidak ditemukan.',
            ]);
    }

    public function test_priority_must_be_one_of_the_allowed_values(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['priority' => 'critical']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority' => 'Prioritas harus Low, Medium, High, atau Urgent.']);
    }

    public function test_every_new_task_starts_in_back_log_and_requires_review_and_evidence(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['status' => 'done', 'requires_review' => false, 'evidence_required' => false]))
            ->assertCreated()
            ->assertJsonPath('data.status', TaskStatus::Backlog->value)
            ->assertJsonPath('data.requires_review', true)
            ->assertJsonPath('data.evidence_required', true);
    }

    public function test_pics_must_be_active_accounts_with_a_pic_role(): void
    {
        foreach ([$this->manager, $this->admin] as $pic) {
            $this->actingAs($this->admin)
                ->postJson('/api/tasks', $this->payload(['pic_ids' => [$pic->id]]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['pic_ids.0' => 'PIC harus akun aktif dengan role Staff, Freelance, atau Supervisor.']);
        }

        $this->actingAs($this->admin)
            ->postJson('/api/tasks', $this->payload(['pic_ids' => [999]]))
            ->assertJsonValidationErrors(['pic_ids.0' => 'PIC harus akun aktif dengan role Staff, Freelance, atau Supervisor.']);

        $this->actingAs($this->admin)
            ->postJson('/api/tasks', $this->payload(['pic_ids' => $this->staff->id]))
            ->assertJsonValidationErrors(['pic_ids' => 'PIC tidak valid.']);

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_deadline_cannot_be_in_the_past_or_before_the_start_date(): void
    {
        $message = 'Deadline tidak boleh sebelum hari ini atau sebelum tanggal mulai.';

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['deadline' => '2026-10-22']))
            ->assertJsonValidationErrors(['deadline' => $message]);

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['start_date' => '2026-10-28', 'deadline' => '2026-10-27']))
            ->assertJsonValidationErrors(['deadline' => $message]);

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['deadline' => '23/10/2026']))
            ->assertJsonValidationErrors(['deadline' => 'Deadline harus berformat YYYY-MM-DD.']);

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['deadline' => '2026-10-23']))
            ->assertCreated();
    }

    public function test_title_is_limited_to_150_characters(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['title' => str_repeat('a', 151)]))
            ->assertJsonValidationErrors(['title' => 'Judul tugas maksimal 150 karakter.']);
    }

    // Kewajiban QA

    public function test_an_inactive_or_deleted_category_cannot_be_chosen(): void
    {
        $inactive = TaskCategory::create(['name' => 'Lama', 'description' => 'x', 'is_active' => false]);
        $deleted = TaskCategory::create(['name' => 'Hapus', 'description' => 'x']);
        $deleted->delete();

        foreach ([$inactive, $deleted] as $category) {
            $this->actingAs($this->manager)
                ->postJson('/api/tasks', $this->payload(['category_id' => $category->id]))
                ->assertJsonValidationErrors(['category_id' => 'Kategori pekerjaan tidak ditemukan.']);
        }
    }

    public function test_lainnya_requires_a_description_that_other_categories_drop(): void
    {
        $other = TaskCategory::where('code', TaskCategory::CODE_OTHER)->firstOrFail();

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['category_id' => $other->id]))
            ->assertJsonValidationErrors(['category_other_description' => 'Keterangan jenis pekerjaan wajib diisi.']);

        $this->postJson('/api/tasks', $this->payload(['category_id' => $other->id, 'category_other_description' => 'Dekorasi']))
            ->assertCreated()
            ->assertJsonPath('data.category_other_description', 'Dekorasi');

        $this->postJson('/api/tasks', $this->payload(['title' => 'Poster', 'category_other_description' => 'Diabaikan']))
            ->assertCreated()
            ->assertJsonPath('data.category_other_description', null);
    }

    // Pengiriman berulang

    public function test_identical_resubmission_does_not_create_a_second_task(): void
    {
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();

        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload())
            ->assertConflict()
            ->assertJsonPath('message', 'Tugas yang sama baru saja dikirim. Periksa daftar tugas sebelum mengirim ulang.');

        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_same_task_can_be_sent_again_after_the_duplicate_window(): void
    {
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();

        $this->travel(11)->seconds();

        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();

        $this->assertDatabaseCount('tasks', 2);
    }

    public function test_rejected_submission_does_not_block_the_corrected_one(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', $this->payload(['priority' => 'critical']))
            ->assertUnprocessable();

        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();
    }

    public function test_different_tasks_sent_back_to_back_are_both_created(): void
    {
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload(['title' => 'Tugas lain']))->assertCreated();

        $this->assertDatabaseCount('tasks', 2);
    }

    public function test_equivalent_payload_sent_differently_is_still_a_duplicate(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/tasks', [
                'title' => 'Desain banner promo',
                'division_id' => $this->marketing->id,
                'category_id' => $this->category->id,
                'pic_ids' => [$this->staff->id],
            ])
            ->assertCreated();

        $variants = [
            'urutan key berbeda' => [
                'pic_ids' => [$this->staff->id],
                'title' => 'Desain banner promo',
                'division_id' => $this->marketing->id,
                'category_id' => $this->category->id,
            ],
            'id sebagai string' => [
                'title' => 'Desain banner promo',
                'division_id' => (string) $this->marketing->id,
                'category_id' => $this->category->id,
                'pic_ids' => [(string) $this->staff->id],
            ],
            'default dikirim eksplisit' => [
                'title' => 'Desain banner promo',
                'division_id' => $this->marketing->id,
                'category_id' => $this->category->id,
                'pic_ids' => [$this->staff->id],
                'priority' => 'medium',
                'status' => 'backlog',
                'requires_review' => false,
            ],
            'field opsional dikirim null' => [
                'title' => 'Desain banner promo',
                'division_id' => $this->marketing->id,
                'category_id' => $this->category->id,
                'pic_ids' => [$this->staff->id],
                'description' => null,
                'deadline' => null,
            ],
        ];

        foreach ($variants as $variant => $payload) {
            $this->actingAs($this->manager)
                ->postJson('/api/tasks', $payload)
                ->assertConflict();
        }

        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_identical_request_arriving_while_the_first_is_saving_is_rejected(): void
    {
        $service = app(TaskService::class);
        $data = ['title' => 'Desain banner promo', 'division_id' => $this->marketing->id, 'pic_ids' => [$this->staff->id]];
        $secondRejected = false;

        // The second request arrives after the first took the guard but before its row is stored.
        Task::creating(function () use ($service, $data, &$secondRejected) {
            Task::flushEventListeners();

            try {
                $service->create($this->manager, $data);
            } catch (DuplicateTaskSubmissionException) {
                $secondRejected = true;
            }
        });

        $service->create($this->manager, $data);

        $this->assertTrue($secondRejected);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_same_task_from_two_accounts_is_not_a_duplicate(): void
    {
        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();
        $this->actingAs($this->admin)->postJson('/api/tasks', $this->payload())->assertCreated();

        $this->assertDatabaseCount('tasks', 2);
    }

    public function test_failed_save_releases_the_duplicate_guard(): void
    {
        Task::creating(fn () => throw new \RuntimeException('Database down'));

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload());
            $this->fail('The save should have failed.');
        } catch (\RuntimeException) {
        }

        Task::flushEventListeners();

        $this->actingAs($this->manager)->postJson('/api/tasks', $this->payload())->assertCreated();
    }

    // Pilihan form

    public function test_admin_create_options_list_every_division_and_every_eligible_pic(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/tasks/create-options')
            ->assertOk()
            ->assertJsonPath('data.divisions', [
                ['id' => $this->finance->id, 'code_division' => 'FIN', 'name' => 'Finance'],
                ['id' => $this->marketing->id, 'code_division' => 'MKT', 'name' => 'Marketing'],
            ])
            ->assertJsonPath('data.pics', [
                ['id' => $this->financeStaff->id, 'fullname' => 'fin.staff', 'role' => Role::EMPLOYEE, 'division' => ['id' => $this->finance->id, 'code_division' => 'FIN', 'name' => 'Finance']],
                ['id' => $this->staff->id, 'fullname' => 'mkt.staff', 'role' => Role::EMPLOYEE, 'division' => ['id' => $this->marketing->id, 'code_division' => 'MKT', 'name' => 'Marketing']],
            ])
            ->assertJsonPath('data.defaults', ['priority' => 'medium'])
            ->assertJsonCount(4, 'data.priorities')
            ->assertJsonPath('data.categories.8.code', TaskCategory::CODE_OTHER);
    }

    public function test_manager_create_options_list_every_division_and_pics_of_every_division(): void
    {
        $this->actingAs($this->manager)
            ->getJson('/api/tasks/create-options')
            ->assertOk()
            ->assertJsonCount(2, 'data.divisions')
            ->assertJsonCount(2, 'data.pics');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Desain banner promo',
            'division_id' => $this->marketing->id,
            'category_id' => $this->category->id,
            'pic_ids' => [$this->staff->id],
            ...$overrides,
        ];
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
