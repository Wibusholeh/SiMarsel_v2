<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_only_admin_managers_and_supervisors_reach_the_category_master(): void
    {
        foreach ([Role::ADMIN, Role::MANAGER, Role::SUPERVISOR] as $role) {
            $this->actingAs($this->account($role))->getJson('/api/task-categories')->assertOk()->assertJsonCount(9, 'data');
        }

        foreach ([Role::EMPLOYEE, Role::FREELANCE] as $role) {
            $this->actingAs($this->account($role));
            $id = TaskCategory::value('id');

            $this->getJson('/api/task-categories')->assertForbidden();
            $this->getJson("/api/task-categories/{$id}")->assertForbidden();
            $this->postJson('/api/task-categories', ['name' => 'Baru', 'description' => 'x'])->assertForbidden();
            $this->patchJson("/api/task-categories/{$id}", ['name' => 'Baru'])->assertForbidden();
            $this->patchJson("/api/task-categories/{$id}/status", ['is_active' => false])->assertForbidden();
            $this->deleteJson("/api/task-categories/{$id}")->assertForbidden();
        }
    }

    public function test_a_category_is_created_edited_toggled_and_deleted(): void
    {
        $this->actingAs($manager = $this->account(Role::MANAGER));

        $this->postJson('/api/task-categories', [])->assertJsonValidationErrors(['name', 'description']);
        $this->postJson('/api/task-categories', ['name' => 'DESAIN', 'description' => 'x'])
            ->assertJsonValidationErrors(['name' => 'Nama kategori sudah digunakan.']);

        $id = $this->postJson('/api/task-categories', ['name' => 'Legal', 'description' => 'Perizinan.'])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.can_delete', true)
            ->json('data.id');

        $this->patchJson("/api/task-categories/{$id}", ['name' => 'legal'])->assertOk()->assertJsonPath('data.name', 'legal');
        $this->patchJson("/api/task-categories/{$id}", ['name' => 'desain'])->assertJsonValidationErrors('name');
        $this->patchJson("/api/task-categories/{$id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.can_activate', true);
        $this->deleteJson("/api/task-categories/{$id}")->assertOk();

        $this->assertSoftDeleted('task_categories', ['id' => $id, 'deleted_by' => $manager->id]);
        $this->getJson("/api/task-categories/{$id}")->assertNotFound();
        $this->postJson('/api/task-categories', ['name' => 'Legal', 'description' => 'x'])->assertJsonValidationErrors('name');
    }

    public function test_only_an_admin_deletes_a_used_category_and_the_task_keeps_it(): void
    {
        $category = TaskCategory::where('code', 'desain')->firstOrFail();
        $task = Task::factory()->create(['category_id' => $category->id, 'status' => TaskStatus::Done]);
        // A deleted task still counts as use.
        $task->delete();

        foreach ([Role::MANAGER, Role::SUPERVISOR] as $role) {
            $this->actingAs($this->account($role))->getJson("/api/task-categories/{$category->id}")
                ->assertJsonPath('data.can_delete', false)
                ->assertJsonPath('data.can_deactivate', true);
            $this->deleteJson("/api/task-categories/{$category->id}")->assertForbidden();
        }

        $task->restore();
        $this->actingAs($admin = $this->account(Role::ADMIN))->deleteJson("/api/task-categories/{$category->id}")->assertOk();

        $this->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.category.name', 'Desain')
            ->assertJsonPath('data.category.is_deleted', true);
        $this->getJson('/api/tasks/create-options')->assertJsonMissing(['code' => 'desain']);
    }

    public function test_lainnya_is_maintained_by_an_admin_only_and_listed_last(): void
    {
        $other = TaskCategory::where('code', TaskCategory::CODE_OTHER)->firstOrFail();
        TaskCategory::create(['name' => 'Zonasi', 'description' => 'x']);

        foreach ([Role::MANAGER, Role::SUPERVISOR] as $role) {
            $this->actingAs($this->account($role));
            $this->patchJson("/api/task-categories/{$other->id}", ['description' => 'y'])->assertForbidden();
            $this->patchJson("/api/task-categories/{$other->id}/status", ['is_active' => false])->assertForbidden();
            $this->deleteJson("/api/task-categories/{$other->id}")->assertForbidden();
        }

        $this->actingAs($this->account(Role::ADMIN));
        $categories = $this->getJson('/api/tasks/create-options')->json('data.categories');
        $this->assertSame(TaskCategory::CODE_OTHER, end($categories)['code']);
        $this->patchJson("/api/task-categories/{$other->id}", ['name' => 'Lain-lain'])->assertOk();
    }

    public function test_reseeding_keeps_changes_made_in_the_application(): void
    {
        TaskCategory::where('code', 'desain')->update(['name' => 'Desain Grafis', 'is_active' => false]);
        TaskCategory::where('code', 'perencanaan')->first()->delete();
        TaskCategory::create(['name' => 'Legal', 'description' => 'x']);

        $this->seed(TaskCategorySeeder::class);
        $this->seed(TaskCategorySeeder::class);

        $this->assertSame(10, TaskCategory::withTrashed()->count());
        $this->assertDatabaseHas('task_categories', ['code' => 'desain', 'name' => 'Desain Grafis', 'is_active' => false]);
        $this->assertNull(TaskCategory::where('code', 'perencanaan')->first());
    }

    public function test_the_data_migration_keeps_shared_names_and_retires_the_other_earlier_categories(): void
    {
        $division = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        DB::table('task_categories')->delete();
        foreach (['Konten', 'Desain', 'Riset'] as $name) {
            DB::table('task_categories')->insert(['name' => $name]);
        }
        $open = Task::factory()->create(['division_id' => $division->id, 'requires_review' => false, 'evidence_required' => false]);
        $done = Task::factory()->create(['division_id' => $division->id, 'status' => TaskStatus::Done, 'requires_review' => false, 'evidence_required' => false]);

        (require database_path('migrations/2026_12_23_000002_migrate_task_category_data.php'))->up();
        $this->seed(TaskCategorySeeder::class);

        $this->assertSame(11, TaskCategory::count());
        $this->assertSame(1, TaskCategory::where('name', 'Desain')->where('code', 'desain')->where('is_active', true)->count());
        $this->assertSame(2, TaskCategory::where('is_active', false)->whereIn('name', ['Konten', 'Riset'])->count());
        $this->assertTrue($open->fresh()->requires_review && $open->fresh()->evidence_required);
        $this->assertFalse($done->fresh()->requires_review || $done->fresh()->evidence_required);
    }

    private function account(string $role): Account
    {
        static $number = 0;
        $number++;

        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => Division::firstOrCreate(['code_division' => 'MKT'], ['name' => 'Marketing'])->id,
            'fullname' => "akun {$number}",
            'username' => "akun.{$number}",
            'password' => 'Password123!',
        ]);
    }
}
