<?php

namespace Tests\Feature\Task;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCategoryHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $staff;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DivisionSeeder::class, RoleSeeder::class, PermissionSeeder::class, TaskCategorySeeder::class]);
        $this->division = Division::where('code_division', 'MKT')->firstOrFail();
        $this->manager = $this->account(Role::MANAGER);
        $this->staff = $this->account(Role::EMPLOYEE);
    }

    public function test_wrongly_typed_values_are_validation_errors(): void
    {
        $task = $this->task('desain');
        $this->actingAs($this->manager);
        $create = ['title' => 'Uji', 'division_id' => $this->division->id, 'category_id' => $this->category('desain')->id];

        foreach (['category_id' => [[1], true], 'start_date' => [['2030-01-01']], 'deadline' => [['2030-01-01']]] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson('/api/tasks', ['deadline' => '2030-01-02', ...$create, $field => $value])
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->patchJson("/api/tasks/{$task->id}", ['version' => $task->version, $field => $value])
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }

        $this->patchJson("/api/tasks/{$task->id}", ['version' => true, 'title' => 'Uji'])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
    }

    public function test_a_stale_edit_resending_an_inactive_category_is_a_conflict(): void
    {
        $task = $this->task('desain');
        $old = $task->category_id;
        $this->category('desain')->update(['is_active' => false]);
        $task->forceFill(['category_id' => $this->category('operasional')->id, 'version' => $task->version + 1])->save();

        $this->actingAs($this->manager)
            ->patchJson("/api/tasks/{$task->id}", ['version' => $task->version - 1, 'category_id' => $old])
            ->assertConflict()->assertJsonPath('current_version', $task->version);
    }

    public function test_a_category_taken_by_a_task_after_the_policy_check_is_not_deleted_by_a_manager(): void
    {
        $category = $this->category('desain');
        $retrieved = 0;
        TaskCategory::retrieved(function () use (&$retrieved) {
            // The first load is route binding; the second is the locked one inside the delete.
            if (++$retrieved === 2) {
                $this->task('desain');
            }
        });

        $this->actingAs($this->manager)->deleteJson("/api/task-categories/{$category->id}")->assertForbidden();
        $this->assertNotSoftDeleted($category);
    }

    public function test_the_generated_code_fits_its_column(): void
    {
        $this->assertLessThanOrEqual(120, strlen(TaskCategory::create(['name' => str_repeat('a@', 50), 'description' => 'Uji'])->code));
    }

    public function test_a_pic_cannot_send_a_description_for_a_task_that_is_not_lainnya(): void
    {
        $task = $this->task('desain');

        $this->actingAs($this->staff)
            ->patchJson("/api/tasks/{$task->id}", ['version' => $task->version, 'category_other_description' => 'Uji'])
            ->assertUnprocessable();
    }

    private function category(string $code): TaskCategory
    {
        return TaskCategory::where('code', $code)->firstOrFail();
    }

    private function task(string $code): Task
    {
        return Task::factory()->withPics($this->staff)->create([
            'division_id' => $this->division->id,
            'creator_id' => $this->manager->id,
            'category_id' => $this->category($code)->id,
            'start_date' => null,
            'deadline' => null,
        ])->refresh();
    }

    private function account(string $role): Account
    {
        return Account::create([
            'fullname' => "Akun {$role}",
            'username' => strtolower($role).'.uji',
            'password' => 'Scratch-Pass-123!',
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $this->division->id,
        ]);
    }
}
