<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class CreativeDeskDashboardKpiTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/dashboard/kpi';

    private Account $admin;

    private Division $marketing;

    private Division $creative;

    private Division $operations;

    private Account $mktOne;

    private Account $mktTwo;

    private Account $crtOne;

    private Account $crtInactive;

    private Account $opsAccount;

    private Account $noDivisionAccount;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->operations = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->mktOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Ayu Marketing',
            'username' => 'ayu.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->mktTwo = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Bima Marketing',
            'username' => 'bima.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->crtOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->crtInactive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Sinta Eks Creative',
            'username' => 'sinta.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $this->opsAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->operations->id,
            'fullname' => 'Rudi Ops',
            'username' => 'rudi.ops',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->noDivisionAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Tono Tanpa Divisi',
            'username' => 'tono.null',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_guest_receives_401_and_invalid_filters_return_422(): void
    {
        $this->getJson(self::ENDPOINT)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->actingAs($this->admin);

        $this->getJson(self::ENDPOINT.'?month=2026-12&date_from=2026-12-01&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter']);

        $this->getJson(self::ENDPOINT.'?date_from=2026-12-20&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        $this->getJson(self::ENDPOINT.'?apps[]=unknown:1&types[]=Reels&statuses[]=talent:1&division_ids[]=999&pic_ids[]=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0', 'types.0', 'statuses.0', 'division_ids.0', 'pic_ids.0']);
    }

    public function test_empty_dataset_returns_200_with_complete_structure(): void
    {
        $this->actingAs($this->crtOne)
            ->getJson(self::ENDPOINT.'?month=2026-08')
            ->assertOk()
            ->assertJsonPath('data.filter.mode', 'month')
            ->assertJsonPath('data.filter.month', '2026-08')
            ->assertJsonPath('data.calendar', [
                'target' => null,
                'target_status' => 'unavailable',
                'realization' => 0,
                'achievement' => null,
                'difference' => null,
                'remaining' => null,
            ])
            ->assertJsonPath('data.individual', []);
    }

    public function test_calendar_realization_distinguishes_zero_realization_from_missing_posted_status_option(): void
    {
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-10', 'amount' => 10]);

        // Ready content does not earn credit yet; Posted option exists so realization must be 0 (not null).
        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-10',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:6',
        ]);

        $withPostedOption = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data.calendar');

        $this->assertEquals([
            'target' => 10,
            'target_status' => 'available',
            'realization' => 0,
            'achievement' => 0,
            'difference' => -10,
            'remaining' => 10,
        ], $withPostedOption);

        // Remove all Posted creative master options: target stays 10 while realization/metrics become null.
        DB::table('options')
            ->where('key', CreativeDeskDashboardFilter::OPTION_KEY_STATUS)
            ->where('semantic', 'Posted')
            ->delete();

        $withoutPostedOption = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data.calendar');

        $this->assertSame([
            'target' => 10,
            'target_status' => 'available',
            'realization' => null,
            'achievement' => null,
            'difference' => null,
            'remaining' => null,
        ], $withoutPostedOption);
    }

    public function test_november_report_keeps_8_of_10_marketing_realization_after_rina_transfers_to_creative(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $rina = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Rina Staff',
            'username' => 'rina.staff',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->insertKpi([
            'user_id' => $rina->id,
            'kpi_type' => CreativeDeskDashboardFilter::KPI_TYPE_MARKETING,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-05',
            'upload_date' => '2026-11-08',
            'amount' => 10,
        ]);

        for ($day = 1; $day <= 8; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $this->insertContent([
                'title' => "Naskah Rina #{$day}",
                'app' => 'app:1',
                'type' => 'Video',
                'created_date' => $date,
                'upload_date' => $date,
                'production_status' => 'creative:7',
                'pic_account_id' => $rina->id,
                'pic_division_id' => $this->marketing->id,
                'published_date' => $date,
            ]);
        }

        // Rina transfers from Marketing to Creative in December and finishes a Posted video in December.
        $rina->update(['division_id' => $this->creative->id]);

        $this->insertContent([
            'title' => 'Edit Rina Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-02',
            'upload_date' => '2026-12-03',
            'production_status' => 'creative:7',
            'pic_account_id' => $rina->id,
            'pic_division_id' => $this->creative->id,
            'published_date' => '2026-12-03',
        ]);

        $novemberFull = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->json('data.individual');

        $rinaInFull = collect($novemberFull)->where('account_id', $rina->id)->values()->all();
        $this->assertCount(1, $rinaInFull);
        $this->assertSame(CreativeDeskDashboardFilter::KPI_TYPE_MARKETING, $rinaInFull[0]['kpi_type']);
        $this->assertSame(10, $rinaInFull[0]['target']);
        $this->assertSame(8, $rinaInFull[0]['realization']);
        $this->assertEquals(80, $rinaInFull[0]['achievement']);

        $november = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11&pic_ids[]='.$rina->id)
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(1, $november);
        $this->assertSame($rina->id, $november[0]['account_id']);
        $this->assertSame(CreativeDeskDashboardFilter::KPI_TYPE_MARKETING, $november[0]['kpi_type']);
        $this->assertSame($this->creative->id, $november[0]['division']['id']);
        $this->assertSame(10, $november[0]['target']);
        $this->assertSame('available', $november[0]['target_status']);
        $this->assertSame(8, $november[0]['realization']);
        $this->assertEquals(80, $november[0]['achievement']);
        $this->assertSame(-2, $november[0]['difference']);
        $this->assertSame(2, $november[0]['remaining']);

        // Clearing Rina's division later also preserves November's 8 of 10 Marketing realization.
        $rina->update(['division_id' => null]);

        $novemberAfterNullDivision = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11&pic_ids[]='.$rina->id)
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(1, $novemberAfterNullDivision);
        $this->assertNull($novemberAfterNullDivision[0]['division']);
        $this->assertSame(CreativeDeskDashboardFilter::KPI_TYPE_MARKETING, $novemberAfterNullDivision[0]['kpi_type']);
        $this->assertSame(10, $novemberAfterNullDivision[0]['target']);
        $this->assertSame(8, $novemberAfterNullDivision[0]['realization']);
        $this->assertEquals(80, $novemberAfterNullDivision[0]['achievement']);
    }

    public function test_staff_with_both_marketing_and_creative_targets_in_same_period_appears_separately(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $rina = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Rina Dual KPI',
            'username' => 'rina.dual',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        // Both KPI types on the exact same (app, type, work_date) slot in November.
        $this->insertKpi([
            'user_id' => $rina->id,
            'kpi_type' => CreativeDeskDashboardFilter::KPI_TYPE_MARKETING,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-15',
            'upload_date' => '2026-11-18',
            'amount' => 10,
        ]);
        $this->insertKpi([
            'user_id' => $rina->id,
            'kpi_type' => CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-15',
            'upload_date' => '2026-11-18',
            'amount' => 5,
        ]);

        for ($day = 1; $day <= 8; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $this->insertContent([
                'title' => "Skrip Rina #{$day}",
                'created_date' => $date,
                'upload_date' => $date,
                'production_status' => 'creative:7',
                'pic_account_id' => $rina->id,
                'pic_division_id' => $this->marketing->id,
                'published_date' => $date,
            ]);
        }

        for ($day = 16; $day <= 19; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $this->insertContent([
                'title' => "Edit Rina #{$day}",
                'created_date' => $date,
                'upload_date' => $date,
                'production_status' => 'creative:7',
                'pic_account_id' => $rina->id,
                'pic_division_id' => $this->creative->id,
                'published_date' => $date,
            ]);
        }

        $items = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11&pic_ids[]='.$rina->id)
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(2, $items);

        $this->assertSame($rina->id, $items[0]['account_id']);
        $this->assertSame(CreativeDeskDashboardFilter::KPI_TYPE_MARKETING, $items[0]['kpi_type']);
        $this->assertSame(10, $items[0]['target']);
        $this->assertSame(8, $items[0]['realization']);
        $this->assertEquals(80, $items[0]['achievement']);
        $this->assertSame(-2, $items[0]['difference']);
        $this->assertSame(2, $items[0]['remaining']);

        $this->assertSame($rina->id, $items[1]['account_id']);
        $this->assertSame(CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE, $items[1]['kpi_type']);
        $this->assertSame(5, $items[1]['target']);
        $this->assertSame(4, $items[1]['realization']);
        $this->assertEquals(80, $items[1]['achievement']);
        $this->assertSame(-1, $items[1]['difference']);
        $this->assertSame(1, $items[1]['remaining']);
    }

    public function test_multiple_staff_kpis_on_one_calendar_slot_never_multiply_or_combine_targets(): void
    {
        // One calendar plan slot (amount=5) paired with three staff KPIs on the same (app, type, date).
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-10', 'amount' => 5]);

        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 2]);
        $this->insertKpi(['user_id' => $this->mktTwo->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 3]);
        $this->insertKpi(['user_id' => $this->crtOne->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 4]);

        // Two Posted contents (one Marketing PIC, one Creative PIC); multiple events must not duplicate realization.
        $contentOneId = $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-08',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
            'published_date' => '2026-12-10',
        ]);
        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-09',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
            'published_date' => '2026-12-10',
        ]);

        DB::table('events')->insert([
            [
                'content_id' => $contentOneId,
                'user_id' => $this->mktOne->id,
                'field' => 'pic_account_id',
                'from_value' => null,
                'to_value' => (string) $this->mktOne->id,
                'reason' => null,
                'at' => '2026-12-10 09:00:00',
            ],
            [
                'content_id' => $contentOneId,
                'user_id' => $this->crtOne->id,
                'field' => 'production_status',
                'from_value' => 'creative:6',
                'to_value' => 'creative:7',
                'reason' => null,
                'at' => '2026-12-10 15:00:00',
            ],
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        // Calendar target remains 5 (not 15 and not 5+9=14) and realization counts 2 unique contents.
        $this->assertEquals([
            'target' => 5,
            'target_status' => 'available',
            'realization' => 2,
            'achievement' => 40,
            'difference' => -3,
            'remaining' => 3,
        ], $data['calendar']);

        // Ordered by fullname ASC: Ayu Marketing, Bima Marketing, Dimas Creative.
        $this->assertSame(['Ayu Marketing', 'Bima Marketing', 'Dimas Creative'], array_column($data['individual'], 'fullname'));

        $byAccount = collect($data['individual'])->keyBy('account_id');
        $this->assertEquals(2, $byAccount[$this->mktOne->id]['target']);
        $this->assertEquals(1, $byAccount[$this->mktOne->id]['realization']);
        $this->assertEquals(50, $byAccount[$this->mktOne->id]['achievement']);
        $this->assertEquals(-1, $byAccount[$this->mktOne->id]['difference']);
        $this->assertEquals(1, $byAccount[$this->mktOne->id]['remaining']);

        $this->assertEquals(3, $byAccount[$this->mktTwo->id]['target']);
        $this->assertEquals(0, $byAccount[$this->mktTwo->id]['realization']);
        $this->assertEquals(0, $byAccount[$this->mktTwo->id]['achievement']);
        $this->assertEquals(-3, $byAccount[$this->mktTwo->id]['difference']);
        $this->assertEquals(3, $byAccount[$this->mktTwo->id]['remaining']);

        $this->assertEquals(4, $byAccount[$this->crtOne->id]['target']);
        $this->assertEquals(1, $byAccount[$this->crtOne->id]['realization']);
        $this->assertEquals(25, $byAccount[$this->crtOne->id]['achievement']);
    }

    public function test_kpi_realization_uses_posted_semantic_and_upload_date_ignoring_created_and_published_dates(): void
    {
        // Custom creative option with semantic=Posted verifies lookup by semantic instead of hardcoded ID.
        DB::table('options')->insert([
            'id' => 'creative:custom_posted',
            'key' => 'creative',
            'label' => 'Tayang Custom',
            'semantic' => 'Posted',
            'sort' => 99,
            'archived' => false,
            'category' => 'Tayang Custom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-05', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-02', 'upload_date' => '2026-11-25', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->crtOne->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-02', 'upload_date' => '2026-11-25', 'amount' => 4]);

        // Custom Posted status with upload_date in Dec (created_date and published_date in Nov) -> counts in Dec.
        $this->insertContent([
            'created_date' => '2026-11-20',
            'upload_date' => '2026-12-10',
            'published_date' => '2026-11-21',
            'production_status' => 'creative:custom_posted',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);

        // Standard Posted status with upload_date in Dec -> counts in Dec for Creative.
        $this->insertContent([
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-12',
            'published_date' => '2026-12-02',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Posted in November upload_date (even if created_date/published_date are Dec) -> must NOT count in Dec.
        $this->insertContent([
            'created_date' => '2026-12-05',
            'upload_date' => '2026-11-29',
            'published_date' => '2026-12-11',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);

        // Posted without upload_date -> must NOT enter any period.
        $this->insertContent([
            'created_date' => '2026-12-05',
            'upload_date' => null,
            'published_date' => '2026-12-05',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Non-Posted (Ready) with upload_date in Dec -> must NOT count in calendar or individual realization.
        $this->insertContent([
            'created_date' => '2026-12-06',
            'upload_date' => '2026-12-15',
            'production_status' => 'creative:6',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertEquals(2, $data['calendar']['realization']);
        $this->assertEquals(50, $data['calendar']['achievement']);

        $byAccount = collect($data['individual'])->keyBy('account_id');
        $this->assertSame('marketing', $byAccount[$this->mktOne->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->mktOne->id]['realization']);
        $this->assertEquals(25, $byAccount[$this->mktOne->id]['achievement']);

        $this->assertSame('creative', $byAccount[$this->crtOne->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->crtOne->id]['realization']);
        $this->assertEquals(25, $byAccount[$this->crtOne->id]['achievement']);
    }

    public function test_month_period_boundaries_include_first_and_last_upload_date_edges(): void
    {
        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'work_date' => '2026-11-01', 'amount' => 2]);
        $this->insertKpi(['user_id' => $this->crtOne->id, 'kpi_type' => 'creative', 'work_date' => '2026-11-30', 'amount' => 2]);

        // Outside before start (Oct 31 upload_date).
        $this->insertContent([
            'upload_date' => '2026-10-31',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);

        // Exact start edge (Nov 1 upload_date).
        $this->insertContent([
            'upload_date' => '2026-11-01',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);
        $this->insertContent([
            'upload_date' => '2026-11-01',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Exact end edge (Nov 30 upload_date).
        $this->insertContent([
            'upload_date' => '2026-11-30',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);
        $this->insertContent([
            'upload_date' => '2026-11-30',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Outside after end (Dec 1 upload_date) and null upload_date.
        $this->insertContent([
            'upload_date' => '2026-12-01',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);
        $this->insertContent([
            'upload_date' => null,
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(4, $data['calendar']['realization']);

        $byAccount = collect($data['individual'])->keyBy('account_id');
        $this->assertSame(2, $byAccount[$this->mktOne->id]['realization']);
        $this->assertEquals(100, $byAccount[$this->mktOne->id]['achievement']);
        $this->assertSame(2, $byAccount[$this->crtOne->id]['realization']);
        $this->assertEquals(100, $byAccount[$this->crtOne->id]['achievement']);
    }

    public function test_distinguishes_zero_target_null_target_realization_without_kpi_and_unknown_kpi_type(): void
    {
        // All calendar_plans.amount NULL -> unavailable (not zero).
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-01', 'amount' => null]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-02', 'amount' => null]);

        // Target 0 for mktOne; realization without KPI for crtOne; unknown kpi_type for opsAccount;
        // explicit marketing kpi_type on null-division account.
        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 0]);
        $this->insertKpi(['user_id' => $this->opsAccount->id, 'kpi_type' => 'other', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 10]);
        $this->insertKpi(['user_id' => $this->noDivisionAccount->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 6]);

        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-05',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);
        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-06',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame([
            'target' => null,
            'target_status' => 'unavailable',
            'realization' => 2,
            'achievement' => null,
            'difference' => null,
            'remaining' => null,
        ], $data['calendar']);

        $byAccount = collect($data['individual'])->keyBy('account_id');

        // Target 0 -> target_status=zero, achievement=null, difference=1, remaining=0.
        $this->assertSame('marketing', $byAccount[$this->mktOne->id]['kpi_type']);
        $this->assertSame(0, $byAccount[$this->mktOne->id]['target']);
        $this->assertSame('zero', $byAccount[$this->mktOne->id]['target_status']);
        $this->assertSame(1, $byAccount[$this->mktOne->id]['realization']);
        $this->assertNull($byAccount[$this->mktOne->id]['achievement']);
        $this->assertSame(1, $byAccount[$this->mktOne->id]['difference']);
        $this->assertSame(0, $byAccount[$this->mktOne->id]['remaining']);

        // Realization exists without KPI -> staff appears with unavailable target and creative kpi_type.
        $this->assertSame('creative', $byAccount[$this->crtOne->id]['kpi_type']);
        $this->assertNull($byAccount[$this->crtOne->id]['target']);
        $this->assertSame('unavailable', $byAccount[$this->crtOne->id]['target_status']);
        $this->assertSame(1, $byAccount[$this->crtOne->id]['realization']);
        $this->assertNull($byAccount[$this->crtOne->id]['achievement']);
        $this->assertNull($byAccount[$this->crtOne->id]['difference']);
        $this->assertNull($byAccount[$this->crtOne->id]['remaining']);

        // Unknown kpi_type -> target preserved, realization and metrics are null.
        $this->assertSame('other', $byAccount[$this->opsAccount->id]['kpi_type']);
        $this->assertSame(10, $byAccount[$this->opsAccount->id]['target']);
        $this->assertSame('available', $byAccount[$this->opsAccount->id]['target_status']);
        $this->assertNull($byAccount[$this->opsAccount->id]['realization']);
        $this->assertNull($byAccount[$this->opsAccount->id]['achievement']);
        $this->assertNull($byAccount[$this->opsAccount->id]['difference']);
        $this->assertNull($byAccount[$this->opsAccount->id]['remaining']);

        // Account with NULL division still computes realization from its stored marketing kpi_type.
        $this->assertNull($byAccount[$this->noDivisionAccount->id]['division']);
        $this->assertSame('marketing', $byAccount[$this->noDivisionAccount->id]['kpi_type']);
        $this->assertSame(6, $byAccount[$this->noDivisionAccount->id]['target']);
        $this->assertSame(0, $byAccount[$this->noDivisionAccount->id]['realization']);
        $this->assertEquals(0, $byAccount[$this->noDivisionAccount->id]['achievement']);
        $this->assertSame(-6, $byAccount[$this->noDivisionAccount->id]['difference']);
        $this->assertSame(6, $byAccount[$this->noDivisionAccount->id]['remaining']);

        // Adding a calendar_plans row with amount=0 shifts calendar target_status from unavailable to zero.
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-03', 'amount' => 0]);

        $zeroCalendar = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data.calendar');

        $this->assertSame([
            'target' => 0,
            'target_status' => 'zero',
            'realization' => 2,
            'achievement' => null,
            'difference' => 2,
            'remaining' => 0,
        ], $zeroCalendar);
    }

    public function test_retains_inactive_accounts_includes_archived_posted_contents_and_applies_filter_scope_matrix(): void
    {
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-10', 'amount' => 10]);
        $this->insertCalendarPlan(['app' => 'app:2', 'type' => 'Carousel', 'date' => '2026-12-10', 'amount' => 5]);
        $this->insertCalendarPlan(['app' => 'app:3', 'type' => 'Singlepost', 'date' => '2026-12-10', 'amount' => 4]);

        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 5]);
        $this->insertKpi(['user_id' => $this->crtInactive->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->crtOne->id, 'kpi_type' => 'creative', 'app' => 'app:2', 'type' => 'Carousel', 'work_date' => '2026-12-10', 'amount' => 5]);

        // Active Posted content assigned to inactive Creative account.
        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtInactive->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Archived Posted content MUST stay included in calendar and individual realization.
        $this->insertContent([
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtInactive->id,
            'pic_division_id' => $this->creative->id,
            'archived' => true,
        ]);

        // Posted content for app:2 + Carousel assigned to Marketing.
        $this->insertContent([
            'app' => 'app:2',
            'type' => 'Carousel',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->mktOne->id,
            'pic_division_id' => $this->marketing->id,
        ]);

        // Multi-app and multi-type filter + statuses[] (statuses[] must NOT alter calendar or individual metrics).
        $baseQuery = '?month=2026-12&apps[]=app:1&apps[]=app:2&types[]=Video&types[]=Carousel';
        $withoutStatus = $this->actingAs($this->admin)->getJson(self::ENDPOINT.$baseQuery)->assertOk()->json('data');
        $withStatus = $this->actingAs($this->admin)->getJson(self::ENDPOINT.$baseQuery.'&statuses[]=creative:1')->assertOk()->json('data');

        $this->assertSame(['creative:1'], $withStatus['filter']['statuses']);
        $this->assertSame($withoutStatus['calendar'], $withStatus['calendar']);
        $this->assertSame($withoutStatus['individual'], $withStatus['individual']);
        $this->assertSame(15, $withoutStatus['calendar']['target']);
        $this->assertSame(3, $withoutStatus['calendar']['realization']);

        // pic_ids[] for inactive account narrows individual only; calendar stays 15 / 3.
        $byPic = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.$baseQuery.'&pic_ids[]='.$this->crtInactive->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(15, $byPic['calendar']['target']);
        $this->assertSame(3, $byPic['calendar']['realization']);
        $this->assertCount(1, $byPic['individual']);
        $this->assertSame($this->crtInactive->id, $byPic['individual'][0]['account_id']);
        $this->assertFalse($byPic['individual'][0]['is_active']);
        $this->assertSame(4, $byPic['individual'][0]['target']);
        $this->assertSame(2, $byPic['individual'][0]['realization']);

        // division_ids[] for Marketing narrows individual to Marketing target/credit only; calendar stays unchanged.
        $byDivision = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.$baseQuery.'&division_ids[]='.$this->marketing->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(15, $byDivision['calendar']['target']);
        $this->assertSame(3, $byDivision['calendar']['realization']);
        $this->assertCount(1, $byDivision['individual']);
        $this->assertSame($this->mktOne->id, $byDivision['individual'][0]['account_id']);
        $this->assertSame(5, $byDivision['individual'][0]['target']);
        $this->assertSame(1, $byDivision['individual'][0]['realization']);
    }

    public function test_endpoint_metrics_match_direct_sql_queries_for_same_filters(): void
    {
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-04', 'amount' => 8]);
        $this->insertCalendarPlan(['app' => 'app:2', 'type' => 'Video', 'date' => '2026-12-08', 'amount' => 4]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-09', 'amount' => null]);
        $this->insertCalendarPlan(['app' => 'app:3', 'type' => 'Carousel', 'date' => '2026-12-04', 'amount' => 9]);

        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-04', 'amount' => 5]);
        $this->insertKpi(['user_id' => $this->mktOne->id, 'kpi_type' => 'marketing', 'app' => 'app:2', 'type' => 'Video', 'work_date' => '2026-12-08', 'amount' => 3]);
        $this->insertKpi(['user_id' => $this->crtOne->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-04', 'amount' => 6]);
        $this->insertKpi(['user_id' => $this->crtInactive->id, 'kpi_type' => 'creative', 'app' => 'app:2', 'type' => 'Video', 'work_date' => '2026-12-08', 'amount' => 4]);

        foreach (['2026-12-04', '2026-12-05', '2026-12-06'] as $date) {
            $this->insertContent([
                'app' => 'app:1',
                'type' => 'Video',
                'upload_date' => $date,
                'production_status' => 'creative:7',
                'pic_account_id' => $this->crtOne->id,
                'pic_division_id' => $this->creative->id,
            ]);
        }

        $this->insertContent([
            'app' => 'app:2',
            'type' => 'Video',
            'upload_date' => '2026-12-08',
            'production_status' => 'creative:7',
            'pic_account_id' => $this->crtInactive->id,
            'pic_division_id' => $this->creative->id,
            'archived' => true,
        ]);

        $query = '?month=2026-12&apps[]=app:1&apps[]=app:2&types[]=Video&division_ids[]='.$this->creative->id;
        $api = $this->actingAs($this->admin)->getJson(self::ENDPOINT.$query)->assertOk()->json('data');

        // Independent SQL baseline directly on source tables under F8 rules (Posted, upload_date, include archived).
        $sqlCalTarget = (int) DB::selectOne(
            "SELECT SUM(amount) AS total
            FROM calendar_plans
            WHERE date >= '2026-12-01' AND date < '2027-01-01'
              AND app IN ('app:1', 'app:2')
              AND type = 'Video'"
        )->total;

        $sqlCalReal = (int) DB::selectOne(
            "SELECT COUNT(DISTINCT c.id) AS total
            FROM contents c
            WHERE c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01'
              AND c.app IN ('app:1', 'app:2')
              AND c.type = 'Video'
              AND c.production_status IN (SELECT id FROM options WHERE `key` = 'creative' AND semantic = 'Posted')"
        )->total;

        $sqlKpis = collect(DB::select(
            "SELECT k.user_id, k.kpi_type, SUM(k.amount) AS total
            FROM kpis k
            WHERE k.work_date >= '2026-12-01' AND k.work_date < '2027-01-01'
              AND k.app IN ('app:1', 'app:2')
              AND k.type = 'Video'
              AND EXISTS (SELECT 1 FROM accounts a WHERE a.id = k.user_id AND a.division_id = ?)
            GROUP BY k.user_id, k.kpi_type",
            [$this->creative->id],
        ))->keyBy(fn (object $r) => "{$r->user_id}:{$r->kpi_type}");

        $sqlCrtReal = collect(DB::select(
            "SELECT c.pic_account_id AS user_id, COUNT(DISTINCT c.id) AS total
            FROM contents c
            WHERE c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01'
              AND c.app IN ('app:1', 'app:2')
              AND c.type = 'Video'
              AND c.production_status IN (SELECT id FROM options WHERE `key` = 'creative' AND semantic = 'Posted')
              AND c.pic_division_id = ?
            GROUP BY c.pic_account_id",
            [$this->creative->id],
        ))->pluck('total', 'user_id')->map(fn ($v) => (int) $v)->all();

        $this->assertSame($sqlCalTarget, $api['calendar']['target']);
        $this->assertSame($sqlCalReal, $api['calendar']['realization']);
        $this->assertEquals(round(($sqlCalReal / $sqlCalTarget) * 100, 2), $api['calendar']['achievement']);

        $apiByKey = collect($api['individual'])->keyBy(fn (array $row) => "{$row['account_id']}:{$row['kpi_type']}");
        $this->assertCount(2, $apiByKey);
        foreach ([$this->crtOne->id, $this->crtInactive->id] as $id) {
            $key = "{$id}:creative";
            $expectedTarget = (int) $sqlKpis[$key]->total;
            $this->assertSame($expectedTarget, $apiByKey[$key]['target']);
            $this->assertSame($sqlCrtReal[$id], $apiByKey[$key]['realization']);
            $this->assertEquals(round(($sqlCrtReal[$id] / $expectedTarget) * 100, 2), $apiByKey[$key]['achievement']);
        }
    }

    public function test_repository_rejects_unsupported_staff_column_for_kpi_query(): void
    {
        $repository = app(CreativeDeskDashboardRepository::class);
        $filter = CreativeDeskDashboardFilter::month('2026-12');

        $this->expectException(InvalidArgumentException::class);
        $repository->contentsForKpiQuery($filter, dateColumn: 'upload_date', staffColumn: 'published_by');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertCalendarPlan(array $overrides = []): void
    {
        DB::table('calendar_plans')->insert(array_merge([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 5,
            'color' => '#3A5A40',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertKpi(array $overrides = []): void
    {
        DB::table('kpis')->insert(array_merge([
            'user_id' => $this->mktOne->id,
            'kpi_type' => CreativeDeskDashboardFilter::KPI_TYPE_MARKETING,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'upload_date' => '2026-12-12',
            'amount' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten KPI Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-10',
            'upload_date' => '2026-12-15',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->mktOne->id,
            'pic_account_id' => $this->crtOne->id,
            'pic_division_id' => $this->creative->id,
            'script_ready_at' => null,
            'production_done_at' => null,
            'published_date' => null,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
