<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\CalendarPlanDivision;
use App\Models\Content;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CreativeDeskTargetManagementTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED_ENDPOINT = '/api/creative-desk/targets/shared';

    private const INDIVIDUAL_ENDPOINT = '/api/creative-desk/targets/individual';

    private const KPI_ENDPOINT = '/api/creative-desk/dashboard/kpi';

    private Division $creativeDivision;

    private Division $marketingDivision;

    private Division $operationsDivision;

    private Account $creativeSupervisor;

    private Account $marketingSupervisor;

    private Account $operationsSupervisor;

    private Account $noDivisionSupervisor;

    private Account $creativeStaff;

    private Account $marketingStaff;

    private Account $admin;

    private Account $manager;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $supervisorRoleId = (int) Role::where('code_role', Role::SUPERVISOR)->value('id');
        $employeeRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $adminRoleId = (int) Role::where('code_role', Role::ADMIN)->value('id');
        $managerRoleId = (int) Role::where('code_role', Role::MANAGER)->value('id');

        $this->creativeDivision = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->marketingDivision = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->operationsDivision = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->creativeSupervisor = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Rafi SPV Creative',
            'username' => 'rafi.spvcrt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->marketingSupervisor = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Sari SPV Marketing',
            'username' => 'sari.spvmkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->operationsSupervisor = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => $this->operationsDivision->id,
            'fullname' => 'Budi SPV Ops',
            'username' => 'budi.spvops',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->noDivisionSupervisor = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => null,
            'fullname' => 'Dina SPV Null',
            'username' => 'dina.spvnull',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativeStaff = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->marketingStaff = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->admin = Account::create([
            'role_id' => $adminRoleId,
            'division_id' => null,
            'fullname' => 'Admin Sistem',
            'username' => 'admin.sys',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->manager = Account::create([
            'role_id' => $managerRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Taufik Manager',
            'username' => 'taufik.mgr',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_marketing_supervisor_upserts_shared_target_with_matching_divisions_and_no_warnings(): void
    {
        // (a) Marketing Supervisor sets shared 100 = Creative 60 + Marketing 40 -> 200, warnings: [].
        $response = $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 100,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 60],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 40],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.app', 'app:1')
            ->assertJsonPath('data.type', 'Video')
            ->assertJsonPath('data.date', '2026-12-10')
            ->assertJsonPath('data.amount', 100)
            ->assertJsonPath('warnings', []);

        $this->assertDatabaseHas('calendar_plans', [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 100,
        ]);
        $this->assertDatabaseHas('calendar_plan_divisions', [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'division_id' => $this->creativeDivision->id,
            'amount' => 60,
        ]);
        $this->assertDatabaseHas('calendar_plan_divisions', [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'division_id' => $this->marketingDivision->id,
            'amount' => 40,
        ]);
        $this->assertSame(2, CalendarPlanDivision::count());
    }

    public function test_shared_target_returns_warning_when_division_sum_differs_from_total_while_still_saving(): void
    {
        // (b) Division allocation 50 + 40 = 90 vs total 100 returns 200 with clear warning and persists data.
        $response = $this->actingAs($this->creativeSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Carousel',
                'date' => '2026-12-11',
                'amount' => 100,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 50],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 40],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.amount', 100)
            ->assertJsonPath('warnings', [
                'Total pembagian divisi (90) tidak sama dengan target bersama (100).',
            ]);

        $this->assertDatabaseHas('calendar_plans', [
            'app' => 'app:1',
            'type' => 'Carousel',
            'date' => '2026-12-11',
            'amount' => 100,
        ]);
        $this->assertSame(2, CalendarPlanDivision::where('app', 'app:1')->where('type', 'Carousel')->count());
    }

    public function test_resubmitting_shared_target_replaces_old_division_rows_and_preserves_calendar_plan_color(): void
    {
        // (c) Resubmitting the same slot replaces existing division rows cleanly and keeps calendar_plans.color untouched.
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-12',
            'amount' => 50,
            'color' => '#3A5A40',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-12',
                'amount' => 50,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 30],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 20],
                ],
            ])->assertOk();

        // Resubmit replacing 2 divisions with 1 division (Marketing 80 for total 80).
        $second = $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-12',
                'amount' => 80,
                'divisions' => [
                    ['division_id' => $this->marketingDivision->id, 'amount' => 80],
                ],
            ]);

        $second->assertOk()
            ->assertJsonPath('data.amount', 80)
            ->assertJsonPath('data.color', '#3A5A40')
            ->assertJsonCount(1, 'data.divisions')
            ->assertJsonPath('warnings', []);

        $this->assertSame(1, CalendarPlanDivision::where('app', 'app:1')->where('type', 'Video')->where('date', '2026-12-12')->count());
        $this->assertSame(
            '#3A5A40',
            DB::table('calendar_plans')->where('app', 'app:1')->where('type', 'Video')->where('date', '2026-12-12')->value('color'),
        );
    }

    public function test_non_supervisors_and_other_division_supervisors_receive_403_for_shared_target(): void
    {
        // (d) Regular staff, Admin, Manager, Operations SPV, null-division SPV receive 403; guest receives 401.
        $payload = [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 10,
            'divisions' => [],
        ];

        $this->putJson(self::SHARED_ENDPOINT, $payload)->assertUnauthorized();

        foreach ([
            $this->creativeStaff,
            $this->marketingStaff,
            $this->admin,
            $this->manager,
            $this->operationsSupervisor,
            $this->noDivisionSupervisor,
        ] as $actor) {
            $this->actingAs($actor)
                ->putJson(self::SHARED_ENDPOINT, $payload)
                ->assertForbidden()
                ->assertJsonPath('message', 'Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target bersama.');
        }
    }

    public function test_shared_target_validation_rejects_invalid_division_duplicates_negative_amounts_and_invalid_slot_fields(): void
    {
        // (e) Validation 422 on non-CRT/MKT division, duplicate division_id, negative amounts, invalid app/type/date.
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:999',
                'type' => 'Reels',
                'date' => '10-12-2026',
                'amount' => -1,
                'divisions' => [
                    ['division_id' => $this->operationsDivision->id, 'amount' => -5],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['app', 'type', 'date', 'amount', 'divisions.0.division_id', 'divisions.0.amount']);

        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Singlepost',
                'date' => '2026-12-10',
                'amount' => 20,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 10],
                    ['division_id' => $this->creativeDivision->id, 'amount' => 10],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['divisions.0.division_id', 'divisions.1.division_id']);
    }

    public function test_creative_supervisor_upserts_individual_target_for_creative_staff_without_duplicating_rows(): void
    {
        // (f) Creative Supervisor sets an individual target and updates it in place; kpis.upload_date mirrors the slot date.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 12))
            ->assertOk()
            ->assertJsonPath('data.account_id', $this->creativeStaff->id)
            ->assertJsonPath('data.kpi_type', 'creative')
            ->assertJsonPath('data.work_date', '2026-12-10')
            ->assertJsonPath('data.amount', 12)
            ->assertJsonMissingPath('data.upload_date');

        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 15))
            ->assertOk()
            ->assertJsonPath('data.amount', 15);

        $this->assertSame(1, DB::table('kpis')->count());
        $this->assertDatabaseHas('kpis', [
            'user_id' => $this->creativeStaff->id,
            'kpi_type' => 'creative',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'upload_date' => '2026-12-10',
            'amount' => 15,
        ]);
    }

    public function test_individual_target_forbids_cross_division_or_mismatched_kpi_type_and_non_supervisors(): void
    {
        // (g) Cross-division, mismatched kpi_type, and non-SPV actors all receive 403.
        // Creative SPV targeting Marketing staff -> 403.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, [
                'account_id' => $this->marketingStaff->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'amount' => 10,
            ])
            ->assertForbidden();

        // Creative SPV setting kpi_type=marketing even on Creative staff -> 403.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, [
                'account_id' => $this->creativeStaff->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'amount' => 10,
            ])
            ->assertForbidden();

        // Marketing SPV targeting Creative staff -> 403.
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, [
                'account_id' => $this->creativeStaff->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'amount' => 10,
            ])
            ->assertForbidden();

        // Regular staff, Admin, Manager, Operations SPV -> 403.
        foreach ([$this->marketingStaff, $this->admin, $this->manager, $this->operationsSupervisor] as $actor) {
            $this->actingAs($actor)
                ->putJson(self::INDIVIDUAL_ENDPOINT, [
                    'account_id' => $this->marketingStaff->id,
                    'kpi_type' => 'marketing',
                    'app' => 'app:1',
                    'type' => 'Video',
                    'work_date' => '2026-12-10',
                    'amount' => 10,
                ])
                ->assertForbidden();
        }
    }

    public function test_individual_target_ignores_client_upload_date_and_uses_slot_date(): void
    {
        // (h) work_date is the only target period: a client upload_date is ignored and kpis.upload_date mirrors work_date.
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, [
                ...$this->individualPayload($this->marketingStaff, 'marketing', 10),
                'upload_date' => '2027-01-31',
            ])
            ->assertOk();

        $this->assertDatabaseHas('kpis', [
            'user_id' => $this->marketingStaff->id,
            'work_date' => '2026-12-10',
            'upload_date' => '2026-12-10',
        ]);

        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, collect($this->individualPayload($this->marketingStaff, 'marketing', 10))->except('work_date')->all())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work_date']);
    }

    public function test_individual_target_warns_without_blocking_when_total_differs_from_division_allocation(): void
    {
        // Review #2 point 5: individual total vs division allocation on the same app/type/slot -> warning, still saved.
        $this->putShared(10, [[$this->creativeDivision->id, 6], [$this->marketingDivision->id, 4]])->assertOk();

        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 4))
            ->assertOk()
            ->assertJsonPath('warnings', ['Total target individu Creative (4) tidak sama dengan alokasi divisi Creative (6).']);

        $this->assertDatabaseHas('kpis', ['user_id' => $this->creativeStaff->id, 'amount' => 4]);

        // A second Creative staff fills the allocation exactly -> no warning.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->secondCreativeStaff(), 'creative', 2))
            ->assertOk()
            ->assertJsonPath('warnings', []);
    }

    public function test_updating_individual_target_does_not_count_old_and_new_values_together(): void
    {
        $this->putShared(10, [[$this->creativeDivision->id, 6], [$this->marketingDivision->id, 4]])->assertOk();

        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 5))
            ->assertOk()
            ->assertJsonPath('warnings', ['Total target individu Creative (5) tidak sama dengan alokasi divisi Creative (6).']);

        // Updating 5 -> 6 compares 6 (not 11) with the allocation.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 6))
            ->assertOk()
            ->assertJsonPath('warnings', []);
    }

    public function test_individual_target_warns_when_division_allocation_is_not_set(): void
    {
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->marketingStaff, 'marketing', 3))
            ->assertOk()
            ->assertJsonPath('warnings', ['Alokasi divisi Marketing untuk slot target ini belum diatur, sehingga total target individu (3) belum dapat dibandingkan.']);
    }

    public function test_shared_target_warns_when_existing_individual_targets_differ_from_new_allocation(): void
    {
        // Individual targets first, then the allocation changes: the shared endpoint reports the mismatch without blocking.
        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, $this->individualPayload($this->creativeStaff, 'creative', 6))
            ->assertOk();

        $this->putShared(10, [[$this->creativeDivision->id, 6], [$this->marketingDivision->id, 4]])
            ->assertOk()
            ->assertJsonPath('warnings', []);

        $this->putShared(10, [[$this->creativeDivision->id, 7], [$this->marketingDivision->id, 3]])
            ->assertOk()
            ->assertJsonPath('warnings', ['Total target individu Creative (6) tidak sama dengan alokasi divisi Creative (7).']);

        $this->assertDatabaseHas('calendar_plan_divisions', ['division_id' => $this->creativeDivision->id, 'amount' => 7]);
    }

    public function test_target_and_realization_share_the_deadline_month_period(): void
    {
        // Review #2 point 4: a November target is compared with content whose deadline is November, even if Posted in December.
        $this->actingAs($this->marketingSupervisor)->putJson(self::SHARED_ENDPOINT, [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-30',
            'amount' => 1,
            'divisions' => [['division_id' => $this->creativeDivision->id, 'amount' => 1]],
        ])->assertOk();

        $this->actingAs($this->creativeSupervisor)->putJson(self::INDIVIDUAL_ENDPOINT, [
            ...$this->individualPayload($this->creativeStaff, 'creative', 1),
            'work_date' => '2026-11-30',
        ])->assertOk()->assertJsonPath('warnings', []);

        Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-11-30',
            'published_date' => '2026-12-04',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->creativeStaff->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $november = $this->actingAs($this->creativeStaff)->getJson(self::KPI_ENDPOINT.'?month=2026-11')->assertOk()->json('data');
        $this->assertSame([1, 1], [$november['calendar']['target'], $november['calendar']['realization']]);
        $creative = collect($november['divisions'])->firstWhere('division.code_division', 'CRT');
        $this->assertSame([1, 1], [$creative['target'], $creative['realization']]);
        $staff = collect($november['individual'])->firstWhere('account_id', $this->creativeStaff->id);
        $this->assertSame([1, 1], [$staff['target'], $staff['realization']]);

        $december = $this->actingAs($this->creativeStaff)->getJson(self::KPI_ENDPOINT.'?month=2026-12')->assertOk()->json('data');
        $this->assertSame(0, $december['calendar']['realization']);
        $this->assertNull(collect($december['individual'])->firstWhere('account_id', $this->creativeStaff->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function individualPayload(Account $staff, string $kpiType, int $amount): array
    {
        return [
            'account_id' => $staff->id,
            'kpi_type' => $kpiType,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'amount' => $amount,
        ];
    }

    /**
     * @param  list<array{0: int, 1: int}>  $divisions
     */
    private function putShared(int $amount, array $divisions): TestResponse
    {
        return $this->actingAs($this->marketingSupervisor)->putJson(self::SHARED_ENDPOINT, [
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => $amount,
            'divisions' => array_map(fn (array $row): array => ['division_id' => $row[0], 'amount' => $row[1]], $divisions),
        ]);
    }

    private function secondCreativeStaff(): Account
    {
        return Account::create([
            'role_id' => $this->creativeStaff->role_id,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Second Creative Staff',
            'username' => 'second.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_kpi_dashboard_divisions_summarizes_division_targets_and_posted_realizations_including_overachievement(): void
    {
        // (i) divisions summarizes calendar_plan_divisions target vs Posted pic_division_id realization (archived included, >100% allowed).
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 5,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 2],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 3],
                ],
            ])->assertOk();

        // Creative gets 3 Posted contents (including 1 archived) -> exceeds target 2 (achievement 150%, remaining 0).
        foreach ([false, false, true] as $archived) {
            Content::factory()->create([
                'app' => 'app:1',
                'type' => 'Video',
                'upload_date' => '2026-12-10',
                'production_status' => 'creative:7',
                'pic_account_id' => $this->creativeStaff->id,
                'pic_division_id' => $this->creativeDivision->id,
                'archived' => $archived,
            ]);
        }

        // Marketing gets 1 Posted content + 1 Ready (non-Posted, ignored).
        Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-12',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->marketingStaff->id,
            'pic_division_id' => $this->marketingDivision->id,
        ]);
        Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-12',
            'production_status' => 'creative:6',
            'pic_account_id' => $this->marketingStaff->id,
            'pic_division_id' => $this->marketingDivision->id,
        ]);

        $response = $this->actingAs($this->creativeStaff)
            ->getJson(self::KPI_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(5, $response['calendar']['target']);
        $this->assertSame(4, $response['calendar']['realization']);

        $byCode = collect($response['divisions'])->keyBy(fn (array $row): string => $row['division']['code_division']);
        $this->assertCount(2, $byCode);

        $this->assertEquals([
            'division' => [
                'id' => $this->creativeDivision->id,
                'code_division' => 'CRT',
                'name' => 'Creative',
            ],
            'target' => 2,
            'target_status' => 'available',
            'realization' => 3,
            'achievement' => 150,
            'difference' => 1,
            'remaining' => 0,
        ], $byCode['CRT']);

        $this->assertEquals([
            'division' => [
                'id' => $this->marketingDivision->id,
                'code_division' => 'MKT',
                'name' => 'Marketing',
            ],
            'target' => 3,
            'target_status' => 'available',
            'realization' => 1,
            'achievement' => 33.33,
            'difference' => -2,
            'remaining' => 2,
        ], $byCode['MKT']);

        // division_ids[] narrows divisions list alongside individual.
        $filtered = $this->actingAs($this->creativeStaff)
            ->getJson(self::KPI_ENDPOINT.'?month=2026-12&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->json('data.divisions');

        $this->assertCount(1, $filtered);
        $this->assertSame('CRT', $filtered[0]['division']['code_division']);
    }

    public function test_kpi_dashboard_preserves_existing_filter_calendar_and_individual_structure_alongside_divisions(): void
    {
        // (j) Existing filter, calendar, individual keys retain their exact schema and key structure alongside divisions.
        $this->actingAs($this->marketingSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 10,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 6],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 4],
                ],
            ])->assertOk();

        $this->actingAs($this->creativeSupervisor)
            ->putJson(self::INDIVIDUAL_ENDPOINT, [
                'account_id' => $this->creativeStaff->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'upload_date' => '2026-12-15',
                'amount' => 5,
            ])->assertOk();

        Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->creativeStaff->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $data = $this->actingAs($this->creativeStaff)
            ->getJson(self::KPI_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(['filter', 'calendar', 'divisions', 'individual'], array_keys($data));
        $this->assertSame(['target', 'target_status', 'realization', 'achievement', 'difference', 'remaining'], array_keys($data['calendar']));
        $this->assertSame(
            ['account_id', 'fullname', 'username', 'is_active', 'division', 'kpi_type', 'target', 'target_status', 'realization', 'achievement', 'difference', 'remaining'],
            array_keys($data['individual'][0]),
        );
        $this->assertSame(
            ['division', 'target', 'target_status', 'realization', 'achievement', 'difference', 'remaining'],
            array_keys($data['divisions'][0]),
        );
    }

    public function test_calendar_plan_divisions_migration_creates_table_and_rolls_back_cleanly(): void
    {
        // (k) calendar_plan_divisions exists with expected columns and down() drops the table cleanly.
        $this->assertTrue(Schema::hasTable('calendar_plan_divisions'));
        $this->assertEqualsCanonicalizing(
            ['id', 'app', 'type', 'date', 'division_id', 'amount', 'created_at', 'updated_at'],
            Schema::getColumnListing('calendar_plan_divisions'),
        );

        $migration = require database_path('migrations/2026_12_07_150000_create_calendar_plan_divisions_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('calendar_plan_divisions'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('calendar_plan_divisions'));
    }

    public function test_supervisor_in_ops_division_named_marketing_is_forbidden_from_shared_target(): void
    {
        // (f) Supervisor in OPS division with display name 'Marketing' cannot upsert shared target -> 403.
        $this->marketingDivision->update(['name' => 'Marketing Utama']);
        $this->operationsDivision->update(['name' => 'Marketing']);

        $this->actingAs($this->operationsSupervisor)
            ->putJson(self::SHARED_ENDPOINT, [
                'app' => 'app:1',
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 10,
                'divisions' => [
                    ['division_id' => $this->creativeDivision->id, 'amount' => 5],
                    ['division_id' => $this->marketingDivision->id, 'amount' => 5],
                ],
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target bersama.');
    }

    public function test_kpi_dashboard_divisions_only_includes_crt_and_mkt_codes_ignoring_display_name(): void
    {
        // (h) KPI divisions list includes only CRT/MKT codes even when an OPS division is named 'Creative'.
        $this->creativeDivision->update(['name' => 'Creative Utama']);
        $this->operationsDivision->update(['name' => 'Creative']);

        $data = $this->actingAs($this->creativeStaff)
            ->getJson(self::KPI_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $divisionIds = collect($data['divisions'])->pluck('division.id')->all();

        $this->assertEqualsCanonicalizing(
            [$this->creativeDivision->id, $this->marketingDivision->id],
            $divisionIds,
        );
        $this->assertNotContains($this->operationsDivision->id, $divisionIds);
    }
}
