<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Services\CreativeDeskDashboardDeadlineService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreativeDeskDashboardDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/dashboard/deadlines';

    private Account $admin;

    private Account $picUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->picUser = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.creative',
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

    public function test_empty_data_returns_200_with_three_zero_categories_in_order(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->picUser)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-01')
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.upcoming_days', CreativeDeskDashboardDeadlineService::UPCOMING_DAYS)
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 0,
                    'deadline_from' => '2026-12-02',
                    'deadline_to' => '2026-12-04',
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 0,
                    'deadline_from' => '2026-12-01',
                    'deadline_to' => '2026-12-01',
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => '2026-11-30',
                ],
            ]);
    }

    public function test_classifies_overdue_due_today_upcoming_boundaries_and_excludes_null_or_far_future(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 12, 0, 0, 'Asia/Jakarta'));

        $this->insertContent(['title' => 'Overdue kemarin', 'upload_date' => '2026-12-09']);
        $this->insertContent(['title' => 'Overdue awal bulan', 'upload_date' => '2026-12-01']);
        $this->insertContent(['title' => 'Due today', 'upload_date' => '2026-12-10']);
        $this->insertContent(['title' => 'Upcoming H+1', 'upload_date' => '2026-12-11']);
        $this->insertContent(['title' => 'Upcoming H+3', 'upload_date' => '2026-12-13']);
        $this->insertContent(['title' => 'Luar batas H+4', 'upload_date' => '2026-12-14']);
        $this->insertContent(['title' => 'Tanpa deadline', 'upload_date' => null]);

        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-10')
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 2,
                    'deadline_from' => '2026-12-11',
                    'deadline_to' => '2026-12-13',
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 1,
                    'deadline_from' => '2026-12-10',
                    'deadline_to' => '2026-12-10',
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 2,
                    'deadline_from' => null,
                    'deadline_to' => '2026-12-09',
                ],
            ]);
    }

    public function test_day_rollover_at_wib_midnight_shifts_today_and_reclassifies_contents(): void
    {
        $this->insertContent(['title' => 'Deadline 10 Des', 'upload_date' => '2026-12-10']);
        $this->insertContent(['title' => 'Deadline 11 Des', 'upload_date' => '2026-12-11']);
        $this->insertContent(['title' => 'Deadline 14 Des', 'upload_date' => '2026-12-14']);

        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 23, 59, 59, 'Asia/Jakarta'));

        $beforeMidnight = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->json('data');

        $this->assertSame('2026-12-10', $beforeMidnight['today']);
        $this->assertSame([1, 1, 0], array_column($beforeMidnight['categories'], 'count'));
        $this->assertNull($beforeMidnight['categories'][2]['deadline_from']);
        $this->assertSame('2026-12-09', $beforeMidnight['categories'][2]['deadline_to']);

        $this->travelTo(CarbonImmutable::create(2026, 12, 11, 0, 0, 0, 'Asia/Jakarta'));

        $afterMidnight = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->json('data');

        $this->assertSame('2026-12-11', $afterMidnight['today']);
        $this->assertSame([1, 1, 1], array_column($afterMidnight['categories'], 'count'));
        $this->assertNull($afterMidnight['categories'][2]['deadline_from']);
        $this->assertSame('2026-12-10', $afterMidnight['categories'][2]['deadline_to']);
    }

    public function test_published_contents_are_excluded_from_all_categories(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->insertContent(['title' => 'Overdue tayang', 'upload_date' => '2026-12-05', 'production_status' => 'creative:7', 'published_date' => '2026-12-06']);
        $this->insertContent(['title' => 'Due today tayang', 'upload_date' => '2026-12-10', 'production_status' => 'creative:7', 'published_date' => '2026-12-10']);
        $this->insertContent(['title' => 'Upcoming tayang', 'upload_date' => '2026-12-12', 'production_status' => 'creative:7', 'published_date' => '2026-12-09']);
        $this->insertContent(['title' => 'Overdue belum tayang', 'upload_date' => '2026-12-08', 'production_status' => 'creative:6', 'published_date' => null]);

        $counts = array_column(
            $this->actingAs($this->admin)->getJson(self::ENDPOINT)->assertOk()->json('data.categories'),
            'count',
            'key',
        );

        $this->assertSame(['upcoming' => 0, 'due_today' => 0, 'overdue' => 1], $counts);
    }

    public function test_deadline_categories_follow_posted_status_semantic_regardless_of_published_date(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        // (a) Ready (creative:6) with yesterday deadline -> Overdue.
        $this->insertContent([
            'title' => 'Ready overdue',
            'upload_date' => '2026-12-09',
            'production_status' => 'creative:6',
            'published_date' => null,
        ]);

        // (b) Posted (creative:7) with yesterday deadline -> NOT Overdue.
        $this->insertContent([
            'title' => 'Posted deadline kemarin',
            'upload_date' => '2026-12-09',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-09',
        ]);

        // (c) Posted -> Revision (published_date remains stored) with yesterday deadline -> back in Overdue.
        $revertedId = $this->insertContent([
            'title' => 'Posted lalu Revision',
            'upload_date' => '2026-12-09',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-09',
        ]);
        $this->actingAs($this->admin)
            ->patchJson("/api/creative-desk/contents/{$revertedId}/production-status", ['production_status' => 'creative:5'])
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-12-09');

        // (d) Non-Posted with stored published_date and today deadline -> Due Today.
        $this->insertContent([
            'title' => 'Non-Posted ada published_date',
            'upload_date' => '2026-12-10',
            'production_status' => 'creative:4',
            'published_date' => '2026-12-08',
        ]);

        // (e) Posted with tomorrow deadline -> NOT Upcoming.
        $this->insertContent([
            'title' => 'Posted deadline besok',
            'upload_date' => '2026-12-11',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-10',
        ]);

        // (f) Archived non-Posted with yesterday deadline -> excluded.
        $this->insertContent([
            'title' => 'Arsip overdue',
            'upload_date' => '2026-12-09',
            'production_status' => 'creative:5',
            'archived' => true,
        ]);

        $this->assertCategoryCounts(['upcoming' => 0, 'due_today' => 1, 'overdue' => 2]);

        // (j) Posted detection uses options.semantic='Posted', not options.label.
        DB::table('options')->where('id', 'creative:7')->update(['label' => 'Sudah Live Custom']);
        $this->assertCategoryCounts(['upcoming' => 0, 'due_today' => 1, 'overdue' => 2]);
    }

    public function test_trend_and_urgent_contents_past_deadline_and_unpublished_stay_overdue(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->insertContent(['title' => 'Reguler lewat', 'upload_date' => '2026-12-08', 'priority' => 'priority:1']);
        $this->insertContent(['title' => 'Trend lewat', 'upload_date' => '2026-12-08', 'priority' => 'priority:2']);
        $this->insertContent(['title' => 'Urgent lewat', 'upload_date' => '2026-12-09', 'priority' => 'priority:3']);
        $this->insertContent(['title' => 'Urgent sudah tayang', 'upload_date' => '2026-12-07', 'priority' => 'priority:3', 'production_status' => 'creative:7', 'published_date' => '2026-12-08']);

        $counts = array_column(
            $this->actingAs($this->admin)->getJson(self::ENDPOINT)->assertOk()->json('data.categories'),
            'count',
            'key',
        );

        $this->assertSame(['upcoming' => 0, 'due_today' => 0, 'overdue' => 3], $counts);
    }

    public function test_updating_upload_date_moves_content_between_categories(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $contentId = $this->insertContent(['title' => 'Konten dinamis', 'upload_date' => '2026-12-09']);

        $this->assertCategoryCounts(['upcoming' => 0, 'due_today' => 0, 'overdue' => 1]);

        DB::table('contents')->where('id', $contentId)->update(['upload_date' => '2026-12-10']);
        $this->assertCategoryCounts(['upcoming' => 0, 'due_today' => 1, 'overdue' => 0]);

        DB::table('contents')->where('id', $contentId)->update(['upload_date' => '2026-12-12']);
        $this->assertCategoryCounts(['upcoming' => 1, 'due_today' => 0, 'overdue' => 0]);

        DB::table('contents')->where('id', $contentId)->update(['upload_date' => '2026-12-20']);
        $this->assertCategoryCounts(['upcoming' => 0, 'due_today' => 0, 'overdue' => 0]);
    }

    public function test_overdue_includes_unpublished_backlog_from_previous_periods_when_viewing_december(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 1, 10, 0, 0, 'Asia/Jakarta'));

        $this->insertContent(['title' => 'Tunggakan Okt', 'upload_date' => '2026-10-15']);
        $this->insertContent(['title' => 'Tunggakan Nov awal', 'upload_date' => '2026-11-01']);
        $this->insertContent(['title' => 'Tunggakan Nov akhir', 'upload_date' => '2026-11-30']);
        $this->insertContent(['title' => 'Nov sudah tayang', 'upload_date' => '2026-11-20', 'production_status' => 'creative:7', 'published_date' => '2026-11-21']);
        $this->insertContent(['title' => 'Nov diarsipkan', 'upload_date' => '2026-11-25', 'archived' => true]);
        $this->insertContent(['title' => 'Nov tanpa deadline', 'created_date' => '2026-11-10', 'upload_date' => null]);
        $this->insertContent(['title' => 'Due today Des 1', 'upload_date' => '2026-12-01']);
        $this->insertContent(['title' => 'Upcoming Des 2', 'upload_date' => '2026-12-02']);
        $this->insertContent(['title' => 'Upcoming Des 4', 'upload_date' => '2026-12-04']);
        $this->insertContent(['title' => 'Luar batas Des 5', 'upload_date' => '2026-12-05']);

        $expectedCategories = [
            [
                'key' => 'upcoming',
                'label' => 'Upcoming',
                'count' => 2,
                'deadline_from' => '2026-12-02',
                'deadline_to' => '2026-12-04',
            ],
            [
                'key' => 'due_today',
                'label' => 'Due Today',
                'count' => 1,
                'deadline_from' => '2026-12-01',
                'deadline_to' => '2026-12-01',
            ],
            [
                'key' => 'overdue',
                'label' => 'Overdue',
                'count' => 3,
                'deadline_from' => null,
                'deadline_to' => '2026-11-30',
            ],
        ];

        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-01')
            ->assertJsonPath('data.categories', $expectedCategories);

        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.categories', $expectedCategories);

        // Future period still surfaces existing overdue backlog while Upcoming and Due Today remain 0.
        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2027-01')
            ->assertOk()
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 3,
                    'deadline_from' => null,
                    'deadline_to' => '2026-11-30',
                ],
            ]);
    }

    public function test_period_filters_keep_all_overdue_while_scoping_upcoming_and_due_today(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 1, 10, 0, 0, 'Asia/Jakarta'));

        $this->insertContent(['title' => 'Deadline Nov 1', 'upload_date' => '2026-11-01']);
        $this->insertContent(['title' => 'Deadline Nov 30', 'upload_date' => '2026-11-30']);
        $this->insertContent(['title' => 'Deadline Okt 31', 'upload_date' => '2026-10-31']);
        $this->insertContent(['title' => 'Deadline Des 1', 'upload_date' => '2026-12-01']);
        $this->insertContent(['title' => 'Deadline Des 2', 'upload_date' => '2026-12-02']);
        $this->insertContent(['title' => 'Deadline Des 3', 'upload_date' => '2026-12-03']);

        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-01')
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 3,
                    'deadline_from' => null,
                    'deadline_to' => '2026-11-30',
                ],
            ]);

        // Custom date range scopes Upcoming (Des 2 only, excluding Des 3) and Due Today, while Overdue includes all backlog.
        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?date_from=2026-11-28&date_to=2026-12-02')
            ->assertOk()
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 1,
                    'deadline_from' => '2026-12-02',
                    'deadline_to' => '2026-12-02',
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 1,
                    'deadline_from' => '2026-12-01',
                    'deadline_to' => '2026-12-01',
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 3,
                    'deadline_from' => null,
                    'deadline_to' => '2026-11-30',
                ],
            ]);

        // Custom date range starting after today excludes Due Today and earlier Upcoming days, while Overdue stays unbounded.
        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?date_from=2026-12-03&date_to=2026-12-10')
            ->assertOk()
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 1,
                    'deadline_from' => '2026-12-03',
                    'deadline_to' => '2026-12-04',
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 3,
                    'deadline_from' => null,
                    'deadline_to' => '2026-11-30',
                ],
            ]);

        // Mid-month with previous month filter still counts current-month overdue items before today.
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-10')
            ->assertJsonPath('data.categories', [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => 0,
                    'deadline_from' => null,
                    'deadline_to' => null,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => 6,
                    'deadline_from' => null,
                    'deadline_to' => '2026-12-09',
                ],
            ]);
    }

    public function test_shared_filters_narrow_deadline_counts_and_retains_inactive_pics_and_excludes_archived(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $activeCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Rani Creative',
            'username' => 'rani.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $inactiveCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Budi Mantan',
            'username' => 'budi.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $marketingAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia MKT',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $withEvents = $this->insertContent([
            'title' => 'Video CRT aktif',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
            'pic_account_id' => $activeCreative->id,
            'pic_division_id' => $creative->id,
            'upload_date' => '2026-12-10',
        ]);

        $this->insertContent([
            'title' => 'Video CRT nonaktif',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:2',
            'pic_account_id' => $inactiveCreative->id,
            'pic_division_id' => $creative->id,
            'upload_date' => '2026-12-08',
        ]);

        $this->insertContent([
            'title' => 'Carousel MKT',
            'app' => 'app:2',
            'type' => 'Carousel',
            'production_status' => 'creative:1',
            'pic_account_id' => $marketingAccount->id,
            'pic_division_id' => $marketing->id,
            'upload_date' => '2026-12-12',
        ]);

        $this->insertContent([
            'title' => 'Tunggakan Nov CRT nonaktif',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:2',
            'pic_account_id' => $inactiveCreative->id,
            'pic_division_id' => $creative->id,
            'upload_date' => '2026-11-25',
        ]);

        $this->insertContent([
            'title' => 'Tunggakan Nov MKT Carousel',
            'app' => 'app:2',
            'type' => 'Carousel',
            'production_status' => 'creative:1',
            'pic_account_id' => $marketingAccount->id,
            'pic_division_id' => $marketing->id,
            'upload_date' => '2026-11-28',
        ]);

        $this->insertContent([
            'title' => 'Konten arsip tidak dihitung',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
            'pic_account_id' => $activeCreative->id,
            'pic_division_id' => $creative->id,
            'upload_date' => '2026-11-29',
            'archived' => true,
        ]);

        // Multiple events on one content must not duplicate its count.
        DB::table('events')->insert([
            [
                'content_id' => $withEvents,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => '2026-12-09',
                'to_value' => '2026-12-10',
                'reason' => 'Revisi skrip',
                'at' => '2026-12-09 14:00:00',
            ],
            [
                'content_id' => $withEvents,
                'user_id' => $activeCreative->id,
                'field' => 'production_status',
                'from_value' => 'creative:1',
                'to_value' => 'creative:2',
                'reason' => null,
                'at' => '2026-12-10 08:00:00',
            ],
        ]);

        $this->assertCategoryCounts(
            ['upcoming' => 0, 'due_today' => 1, 'overdue' => 2],
            '?month=2026-12&apps[]=app:1',
        );
        $this->assertCategoryCounts(
            ['upcoming' => 1, 'due_today' => 0, 'overdue' => 1],
            '?month=2026-12&types[]=Carousel',
        );
        $this->assertCategoryCounts(
            ['upcoming' => 1, 'due_today' => 1, 'overdue' => 1],
            '?month=2026-12&statuses[]=creative:1',
        );
        $this->assertCategoryCounts(
            ['upcoming' => 0, 'due_today' => 1, 'overdue' => 2],
            '?month=2026-12&division_ids[]='.$creative->id,
        );
        $this->assertCategoryCounts(
            ['upcoming' => 0, 'due_today' => 0, 'overdue' => 2],
            '?month=2026-12&pic_ids[]='.$inactiveCreative->id,
        );
    }

    public function test_endpoint_counts_match_direct_sql_query_on_contents_for_same_filters(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 15, 11, 0, 0, 'Asia/Jakarta'));

        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $picOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'PIC Satu',
            'username' => 'pic.satu',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $picTwo = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'PIC Dua',
            'username' => 'pic.dua',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $rows = [
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-11-20', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:7', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-11-18', 'published_date' => '2026-11-19', 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-11-19', 'published_date' => null, 'archived' => true, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-10', 'published_date' => null, 'archived' => false, 'priority' => 'priority:3'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picTwo->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-14', 'published_date' => null, 'archived' => false, 'priority' => 'priority:2'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-15', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-16', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picTwo->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-18', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-19', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:7', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-12', 'published_date' => '2026-12-12', 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => null, 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:1', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-14', 'published_date' => null, 'archived' => true, 'priority' => 'priority:1'],
            ['app' => 'app:2', 'type' => 'Carousel', 'production_status' => 'creative:2', 'pic_account_id' => $picOne->id, 'pic_division_id' => $creative->id, 'upload_date' => '2026-12-15', 'published_date' => null, 'archived' => false, 'priority' => 'priority:1'],
        ];

        foreach ($rows as $index => $row) {
            $this->insertContent(array_merge(['title' => 'Konten SQL #'.$index], $row));
        }

        $query = '?month=2026-12&apps[]=app:1&types[]=Video&statuses[]=creative:1&division_ids[]='.$creative->id;
        $apiCounts = array_column(
            $this->actingAs($this->admin)->getJson(self::ENDPOINT.$query)->assertOk()->json('data.categories'),
            'count',
            'key',
        );

        // Independent SQL baseline directly on contents until Worksheet endpoints (SAV-11 / SAV-51) exist on dev.
        $sqlRow = DB::selectOne(
            "SELECT
                COALESCE(SUM(CASE WHEN c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01' AND c.upload_date BETWEEN '2026-12-16' AND '2026-12-18' THEN 1 ELSE 0 END), 0) AS upcoming,
                COALESCE(SUM(CASE WHEN c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01' AND c.upload_date = '2026-12-15' THEN 1 ELSE 0 END), 0) AS due_today,
                COALESCE(SUM(CASE WHEN c.upload_date < '2026-12-15' THEN 1 ELSE 0 END), 0) AS overdue
            FROM contents c
            LEFT JOIN options oc ON oc.id = c.production_status AND oc.key = 'creative'
            WHERE c.archived = 0
              AND c.upload_date IS NOT NULL
              AND (oc.semantic IS NULL OR oc.semantic <> 'Posted')
              AND c.app = 'app:1'
              AND c.type = 'Video'
              AND c.production_status = 'creative:1'
              AND c.pic_division_id = ?",
            [$creative->id],
        );

        $expected = [
            'upcoming' => (int) $sqlRow->upcoming,
            'due_today' => (int) $sqlRow->due_today,
            'overdue' => (int) $sqlRow->overdue,
        ];

        $this->assertSame(['upcoming' => 2, 'due_today' => 1, 'overdue' => 3], $expected);
        $this->assertSame($expected, $apiCounts);
    }

    public function test_division_filter_uses_content_pic_division_even_if_pic_account_moves_divisions(): void
    {
        // (j) Content assigned to Creative division keeps its division attribution even when the PIC account moves to Marketing.
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $movingAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Raka Pindah',
            'username' => 'raka.pindah',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->insertContent([
            'title' => 'Konten Tetap Creative',
            'pic_division_id' => $creative->id,
            'pic_account_id' => $movingAccount->id,
            'upload_date' => '2026-12-10',
        ]);

        // Move the account from Creative to Marketing after assignment.
        $movingAccount->update(['division_id' => $marketing->id]);

        $this->assertCategoryCounts(
            ['upcoming' => 0, 'due_today' => 1, 'overdue' => 0],
            '?month=2026-12&division_ids[]='.$creative->id,
        );
        $this->assertCategoryCounts(
            ['upcoming' => 0, 'due_today' => 0, 'overdue' => 0],
            '?month=2026-12&division_ids[]='.$marketing->id,
        );
    }

    /**
     * @param  array<string, int>  $expected
     */
    private function assertCategoryCounts(array $expected, string $query = ''): void
    {
        $actual = array_column(
            $this->actingAs($this->admin)->getJson(self::ENDPOINT.$query)->assertOk()->json('data.categories'),
            'count',
            'key',
        );

        $this->assertSame($expected, $actual);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Deadline Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-11-25',
            'upload_date' => '2026-12-10',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->admin->id,
            'pic_account_id' => $this->picUser->id,
            'pic_division_id' => Division::firstOrCreate(['code_division' => Division::CODE_CREATIVE], ['name' => 'Creative'])->id,
            'published_date' => null,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
