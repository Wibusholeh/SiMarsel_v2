<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskEvidence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = fake()->optional()->dateTimeBetween('-1 month', '+1 week');

        return [
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'division_id' => fn () => Division::create([
                'code_division' => fake()->unique()->bothify('DIV-###??'),
                'name' => fake()->unique()->lexify('Division ??????'),
            ])->id,
            'priority' => fake()->randomElement(TaskPriority::cases()),
            'status' => TaskStatus::Backlog,
            'start_date' => $startDate,
            'deadline' => $startDate ? fake()->dateTimeBetween($startDate, '+1 month') : null,
            'requires_review' => true,
            'evidence_required' => true,
        ];
    }

    /**
     * One link evidence, which every task needs before review.
     */
    public function withEvidence(): static
    {
        return $this->afterCreating(function (Task $task) {
            $task->evidences()->create([
                'submitter_id' => $task->creator_id,
                'type' => TaskEvidence::LINK,
                'url' => 'https://example.com/hasil',
            ]);
        });
    }

    /**
     * Active PICs for the task.
     */
    public function withPics(Account ...$pics): static
    {
        return $this->afterCreating(function (Task $task) use ($pics) {
            foreach ($pics as $pic) {
                $task->assignments()->create(['account_id' => $pic->id, 'assigned_by' => $task->creator_id, 'assigned_at' => now()]);
            }
        });
    }
}
