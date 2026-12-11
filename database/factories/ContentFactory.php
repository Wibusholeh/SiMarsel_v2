<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'app' => fn () => Option::firstOrCreate(
                ['id' => 'app:1'],
                ['key' => 'app', 'label' => 'JadiASN', 'semantic' => '', 'sort' => 0, 'archived' => false],
            )->id,
            'type' => 'Video',
            'type_no' => null,
            'created_date' => now()->toDateString(),
            'upload_date' => null,
            'production_start_date' => null,
            'talent_status' => null,
            'talent_name' => null,
            'production_status' => fn () => Option::firstOrCreate(
                ['id' => 'creative:1'],
                ['key' => 'creative', 'label' => 'Script', 'semantic' => 'Script', 'sort' => 0, 'archived' => false],
            )->id,
            'priority' => 'priority:1',
            'link' => null,
            'notes' => null,
            'sheet' => null,
            'marketing_user_id' => null,
            // Own division so factory rows never collide with divisions a test seeds; pass PIC explicitly when it matters.
            'pic_division_id' => fn () => Division::firstOrCreate(
                ['code_division' => 'FACTORY'],
                ['name' => 'Factory PIC'],
            )->id,
            'pic_account_id' => fn (array $attributes) => Account::firstOrCreate(
                ['username' => 'factory-pic'],
                [
                    'role_id' => Role::firstOrCreate(['code_role' => Role::EMPLOYEE], ['name' => 'Staff'])->id,
                    'division_id' => $attributes['pic_division_id'],
                    'fullname' => 'PIC Produksi Factory',
                    'password' => 'password',
                    'is_active' => true,
                ],
            )->id,
            'script_ready_at' => null,
            'talent_done_at' => null,
            'production_done_at' => null,
            'link_at' => null,
            'published_url' => null,
            'published_date' => null,
            'published_by' => null,
            'archived' => false,
            'revision' => 1,
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived' => true]);
    }
}
