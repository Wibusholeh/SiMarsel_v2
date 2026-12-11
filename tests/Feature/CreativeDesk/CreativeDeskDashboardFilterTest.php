<?php

namespace Tests\Feature\CreativeDesk;

use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class CreativeDeskDashboardFilterTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_FILTER_ROUTE = '/api/_testing/creative-desk/dashboard/filter-probe';

    private Account $admin;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 11, 15, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->employee = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Staf Umum',
            'username' => 'staf.umum',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        // Test-only probe route to verify the shared Form Request and repository without adding a production route.
        Route::middleware(['api', 'auth'])->get(
            self::TEST_FILTER_ROUTE,
            function (CreativeDeskDashboardFilterRequest $request, CreativeDeskDashboardRepository $repository) {
                $filter = $request->filter();

                return response()->json([
                    'data' => [
                        'filter' => $filter->toArray(),
                        'counts' => [
                            'contents' => $repository->contentsQuery($filter)->count(),
                            'kpis' => $repository->kpisQuery($filter)->count(),
                            'calendar_plans' => $repository->calendarPlansQuery($filter)->count(),
                            'events' => $repository->eventsQuery($filter)->count(),
                        ],
                        'items' => $repository->contentsQuery($filter)->pluck('id')->values()->all(),
                    ],
                ]);
            },
        );
    }

    public function test_guest_receives_401_on_master_filters_and_shared_filter_probe(): void
    {
        $this->getJson('/api/creative-desk/dashboard/filters')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->getJson(self::TEST_FILTER_ROUTE)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);
    }

    public function test_authenticated_users_can_access_master_filters_without_extra_role_gate(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/creative-desk/dashboard/filters')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'apps',
                    'types',
                    'statuses',
                    'status_label',
                    'divisions',
                    'pics',
                    'defaults' => ['mode', 'timezone', 'month', 'date_from', 'date_to', 'start_at', 'end_at'],
                ],
            ]);

        $this->actingAs($this->employee)
            ->getJson('/api/creative-desk/dashboard/filters')
            ->assertOk()
            ->assertJsonPath('data.status_label', 'Status Produksi');
    }

    public function test_master_filters_isolate_apps_from_platforms_and_handle_empty_divisions_and_pics(): void
    {
        Platform::factory()->create(['slug' => 'markaz-only', 'name' => 'Markaz Platform']);

        DB::table('options')->insert([
            'id' => 'app:99',
            'key' => 'app',
            'label' => 'Arsip App',
            'semantic' => '',
            'sort' => 99,
            'archived' => true,
            'category' => 'Arsip App',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('options')->insert([
            'id' => 'creative:99',
            'key' => 'creative',
            'label' => 'Status Arsip',
            'semantic' => 'Arsip',
            'sort' => 99,
            'archived' => true,
            'category' => 'Status Arsip',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $inactiveWithHistory = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Raka Eks PIC',
            'username' => 'raka.eks',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $inactiveWithoutHistory = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Tono Nonaktif',
            'username' => 'tono.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $this->insertContent([
            'title' => 'Konten historis',
            'pic_account_id' => $inactiveWithHistory->id,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson('/api/creative-desk/dashboard/filters')
            ->assertOk()
            ->json('data');

        $appIds = array_column($data['apps'], 'id');
        $this->assertCount(10, $appIds);
        $this->assertContains('app:1', $appIds);
        $this->assertNotContains('app:99', $appIds);
        $this->assertNotContains('talent:1', $appIds);
        $this->assertNotContains('markaz-only', $appIds);

        $this->assertSame(['Video', 'Carousel', 'Singlepost'], $data['types']);

        $statusIds = array_column($data['statuses'], 'id');
        $this->assertSame([
            'creative:1',
            'creative:2',
            'creative:3',
            'creative:4',
            'creative:5',
            'creative:6',
            'creative:7',
        ], $statusIds);
        $this->assertSame('Status Produksi', $data['status_label']);

        // contents.pic_division_id is required, so the only division listed is the one the content uses.
        $this->assertSame(['CRT'], array_column($data['divisions'], 'code_division'));

        $picsById = collect($data['pics'])->keyBy('id');
        $this->assertTrue($picsById->has($this->admin->id));
        $this->assertTrue($picsById->has($this->employee->id));
        $this->assertTrue($picsById->has($inactiveWithHistory->id));
        $this->assertFalse($picsById->has($inactiveWithoutHistory->id));

        $this->assertFalse($picsById[$inactiveWithHistory->id]['is_active']);
        $this->assertNull($picsById[$inactiveWithHistory->id]['division_id']);
        $this->assertNull($picsById[$inactiveWithHistory->id]['division']);
        $this->assertArrayNotHasKey('password', $picsById[$inactiveWithHistory->id]);

        $this->assertSame([
            'mode' => 'current_month',
            'timezone' => 'Asia/Jakarta',
            'month' => '2026-11',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
            'start_at' => '2026-11-01T00:00:00+07:00',
            'end_at' => '2026-11-30T23:59:59+07:00',
        ], $data['defaults']);
    }

    public function test_master_filters_return_divisions_and_pic_division_relations_when_present(): void
    {
        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $pic = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.creative',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson('/api/creative-desk/dashboard/filters')
            ->assertOk()
            ->json('data');

        $this->assertSame([
            ['id' => $creative->id, 'code_division' => 'CRT', 'name' => 'Creative'],
            ['id' => $marketing->id, 'code_division' => 'MKT', 'name' => 'Marketing'],
        ], $data['divisions']);

        $picRow = collect($data['pics'])->firstWhere('id', $pic->id);
        $this->assertSame($creative->id, $picRow['division_id']);
        $this->assertSame([
            'id' => $creative->id,
            'code_division' => 'CRT',
            'name' => 'Creative',
        ], $picRow['division']);
    }

    public function test_shared_filter_request_rejects_invalid_periods_and_unknown_master_values(): void
    {
        $this->actingAs($this->admin);

        // Multiple period modes.
        $this->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11&date_from=2026-11-01&date_to=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter' => 'Pilih salah satu filter periode saja: bulan atau rentang tanggal.']);

        // Reversed dates.
        $this->getJson(self::TEST_FILTER_ROUTE.'?date_from=2026-11-20&date_to=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);

        // Partial date range.
        $this->getJson(self::TEST_FILTER_ROUTE.'?date_from=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to' => 'Tanggal akhir wajib diisi.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?date_to=2026-11-30')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from' => 'Tanggal mulai wajib diisi.']);

        // Wrong date and month formats.
        $this->getJson(self::TEST_FILTER_ROUTE.'?date_from=2026-1-5&date_to=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from' => 'Tanggal mulai harus berformat YYYY-MM-DD.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?date_from=2026-02-30&date_to=2026-03-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from' => 'Tanggal mulai harus berformat YYYY-MM-DD.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?month=2026-1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => 'Bulan harus berformat YYYY-MM.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?month=2026-13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => 'Bulan harus berformat YYYY-MM.']);

        // Unknown / cross-key master values.
        $this->getJson(self::TEST_FILTER_ROUTE.'?apps[]=unknown:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0' => 'Apps tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?apps[]=talent:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0' => 'Apps tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?types[]=Reels')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types.0' => 'Tipe konten tidak valid.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?types[]=video')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types.0' => 'Tipe konten tidak valid.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?statuses[]=talent:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['statuses.0' => 'Status Produksi tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?statuses[]=unknown:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['statuses.0' => 'Status Produksi tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?division_ids[]=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_ids.0' => 'Divisi tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?division_ids[]=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division_ids.0' => 'Divisi harus berupa angka.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?pic_ids[]=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_ids.0' => 'PIC Produksi tidak ditemukan.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?pic_ids[]=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_ids.0' => 'PIC Produksi harus berupa angka.']);

        // Duplicate values and non-array shapes.
        $this->getJson(self::TEST_FILTER_ROUTE.'?apps[]=app:1&apps[]=app:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0' => 'Apps tidak boleh dipilih lebih dari sekali.']);

        $this->getJson(self::TEST_FILTER_ROUTE.'?apps=app:1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps' => 'Apps harus berupa daftar.']);
    }

    public function test_asia_jakarta_period_boundaries_include_00_00_and_23_59_edges(): void
    {
        $contentBefore = $this->insertContent([
            'title' => 'Sebelum periode',
            'created_date' => '2026-10-31',
            'production_done_at' => '2026-10-31 23:59:59',
        ]);
        $contentStart = $this->insertContent([
            'title' => 'Tepi awal WIB',
            'created_date' => '2026-11-01',
            'production_done_at' => '2026-11-01 00:00:00',
        ]);
        $contentEnd = $this->insertContent([
            'title' => 'Tepi akhir WIB',
            'created_date' => '2026-11-30',
            'production_done_at' => '2026-11-30 23:59:59',
        ]);
        $contentAfter = $this->insertContent([
            'title' => 'Sesudah periode',
            'created_date' => '2026-12-01',
            'production_done_at' => '2026-12-01 00:00:00',
        ]);

        DB::table('events')->insert([
            [
                'content_id' => $contentBefore,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => null,
                'to_value' => '2026-11-05',
                'reason' => null,
                'at' => '2026-10-31 23:59:59',
            ],
            [
                'content_id' => $contentStart,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => null,
                'to_value' => '2026-11-10',
                'reason' => null,
                'at' => '2026-11-01 00:00:00',
            ],
            [
                'content_id' => $contentEnd,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => '2026-11-10',
                'to_value' => '2026-11-25',
                'reason' => 'Revisi jadwal',
                'at' => '2026-11-30 23:59:59',
            ],
            [
                'content_id' => $contentAfter,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => null,
                'to_value' => '2026-12-05',
                'reason' => null,
                'at' => '2026-12-01 00:00:00',
            ],
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame([$contentStart, $contentEnd], $response['items']);
        $this->assertSame(2, $response['counts']['contents']);
        $this->assertSame(2, $response['counts']['events']);

        $repository = app(CreativeDeskDashboardRepository::class);
        $filter = CreativeDeskDashboardFilter::month('2026-11');

        $doneIds = $repository->contentsQuery($filter, dateColumn: 'production_done_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertSame([$contentStart, $contentEnd], $doneIds);
    }

    public function test_empty_dataset_returns_200_with_zero_counts_and_empty_arrays(): void
    {
        $response = $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?date_from=2026-08-01&date_to=2026-08-31&apps[]=app:1')
            ->assertOk()
            ->json('data');

        $this->assertSame('date_range', $response['filter']['mode']);
        $this->assertNull($response['filter']['month']);
        $this->assertSame(['app:1'], $response['filter']['apps']);
        $this->assertSame([
            'contents' => 0,
            'kpis' => 0,
            'calendar_plans' => 0,
            'events' => 0,
        ], $response['counts']);
        $this->assertSame([], $response['items']);
    }

    public function test_shared_repository_prevents_duplication_and_handles_divisions_and_inactive_accounts(): void
    {
        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $activeCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Dimas Aktif',
            'username' => 'dimas.aktif',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $inactiveCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Sinta Nonaktif',
            'username' => 'sinta.nonaktif',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $marketingOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia MKT 1',
            'username' => 'nadia.mkt1',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $marketingTwo = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Bima MKT 2',
            'username' => 'bima.mkt2',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $noDivisionPic = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Tanpa Divisi',
            'username' => 'tanpa.divisi',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        // Single calendar_plans slot paired with 3 KPI rows on the same (app, type, date).
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-11-15',
            'amount' => 5,
            'color' => '#3A5A40',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('kpis')->insert([
            [
                'user_id' => $marketingOne->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-15',
                'upload_date' => '2026-11-16',
                'amount' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $marketingTwo->id,
                'kpi_type' => 'marketing',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-15',
                'upload_date' => '2026-11-16',
                'amount' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $inactiveCreative->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-15',
                'upload_date' => '2026-11-16',
                'amount' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $noDivisionPic->id,
                'kpi_type' => 'creative',
                'app' => 'app:1',
                'type' => 'Video',
                'work_date' => '2026-11-15',
                'upload_date' => '2026-11-16',
                'amount' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $contentActive = $this->insertContent([
            'title' => 'Konten aktif creative',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
            'pic_account_id' => $activeCreative->id,
            'pic_division_id' => $creative->id,
        ]);

        $contentInactive = $this->insertContent([
            'title' => 'Konten nonaktif creative',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:2',
            'pic_account_id' => $inactiveCreative->id,
            'pic_division_id' => $creative->id,
        ]);

        $contentNoDivision = $this->insertContent([
            'title' => 'Konten tanpa divisi',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
            'pic_account_id' => $noDivisionPic->id,
            'pic_division_id' => $marketing->id,
        ]);

        // Multiple events on the same content to verify content queries never duplicate rows.
        DB::table('events')->insert([
            [
                'content_id' => $contentActive,
                'user_id' => $marketingOne->id,
                'field' => 'production_status',
                'from_value' => 'creative:1',
                'to_value' => 'creative:2',
                'reason' => null,
                'at' => '2026-11-15 09:00:00',
            ],
            [
                'content_id' => $contentActive,
                'user_id' => $marketingTwo->id,
                'field' => 'upload_date',
                'from_value' => '2026-11-15',
                'to_value' => '2026-11-18',
                'reason' => 'Geser jadwal',
                'at' => '2026-11-15 11:00:00',
            ],
            [
                'content_id' => $contentNoDivision,
                'user_id' => $marketingOne->id,
                'field' => 'upload_date',
                'from_value' => null,
                'to_value' => '2026-11-20',
                'reason' => null,
                'at' => '2026-11-15 12:00:00',
            ],
        ]);

        $repository = app(CreativeDeskDashboardRepository::class);

        // Unfiltered November: 1 calendar plan (amount=5), 4 kpi rows (sum=10), 3 contents (including inactive).
        $allFilter = CreativeDeskDashboardFilter::month('2026-11');
        $this->assertSame(1, $repository->calendarPlansQuery($allFilter)->count());
        $this->assertSame(5, (int) $repository->calendarPlansQuery($allFilter)->sum('amount'));
        $this->assertSame(4, $repository->kpisQuery($allFilter)->count());
        $this->assertSame(10, (int) $repository->kpisQuery($allFilter)->sum('amount'));
        $this->assertSame(
            [$contentActive, $contentInactive, $contentNoDivision],
            $repository->contentsQuery($allFilter)->orderBy('id')->pluck('id')->all(),
        );

        // Division filter CRT follows contents.pic_division_id: retains active AND inactive CRT PICs, excludes the MKT content.
        // calendar_plans stays unaffected (still 1 row, amount=5) because it has no division dimension.
        $crtFilter = CreativeDeskDashboardFilter::month('2026-11', divisionIds: [$creative->id]);
        $this->assertSame(
            [$contentActive, $contentInactive],
            $repository->contentsQuery($crtFilter)->orderBy('id')->pluck('id')->all(),
        );
        $this->assertSame(1, $repository->kpisQuery($crtFilter)->count());
        $this->assertSame(4, (int) $repository->kpisQuery($crtFilter)->sum('amount'));
        $this->assertSame(1, $repository->calendarPlansQuery($crtFilter)->count());
        $this->assertSame(5, (int) $repository->calendarPlansQuery($crtFilter)->sum('amount'));
        $this->assertSame(2, $repository->eventsQuery($crtFilter)->count());

        // Status filter only narrows contents/events, not kpis or calendar_plans.
        $statusFilter = CreativeDeskDashboardFilter::month('2026-11', statuses: ['creative:2']);
        $this->assertSame([$contentInactive], $repository->contentsQuery($statusFilter)->pluck('id')->all());
        $this->assertSame(4, $repository->kpisQuery($statusFilter)->count());
        $this->assertSame(1, $repository->calendarPlansQuery($statusFilter)->count());

        // PIC filter for inactive account works via HTTP too (NOTE-03).
        $inactiveResponse = $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11&pic_ids[]='.$inactiveCreative->id)
            ->assertOk()
            ->json('data');

        $this->assertSame([$contentInactive], $inactiveResponse['items']);
        $this->assertSame(1, $inactiveResponse['counts']['contents']);
        $this->assertSame(1, $inactiveResponse['counts']['kpis']);
        $this->assertSame(1, $inactiveResponse['counts']['calendar_plans']);
        $this->assertSame(0, $inactiveResponse['counts']['events']);
    }

    public function test_dashboard_filters_by_pic_ids_and_ignores_legacy_editor_ids_param(): void
    {
        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $picA = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'PIC Alpha',
            'username' => 'pic.alpha',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $picB = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'PIC Beta',
            'username' => 'pic.beta',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $contentA = $this->insertContent(['title' => 'Konten A', 'pic_account_id' => $picA->id]);
        $contentB = $this->insertContent(['title' => 'Konten B', 'pic_account_id' => $picB->id]);

        $filteredByPic = $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11&pic_ids[]='.$picA->id)
            ->assertOk()
            ->json('data');

        $this->assertSame([$contentA], $filteredByPic['items']);
        $this->assertSame(1, $filteredByPic['counts']['contents']);
        $this->assertSame([$picA->id], $filteredByPic['filter']['pic_ids']);
        $this->assertArrayNotHasKey('editor_ids', $filteredByPic['filter']);

        // Legacy editor_ids[] query parameter is ignored (returns 200 unfiltered; never narrows items).
        $legacyParamResponse = $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11&editor_ids[]='.$picA->id)
            ->assertOk()
            ->json('data');

        $this->assertSame([$contentA, $contentB], $legacyParamResponse['items']);
        $this->assertSame(2, $legacyParamResponse['counts']['contents']);
        $this->assertSame([], $legacyParamResponse['filter']['pic_ids']);
        $this->assertArrayNotHasKey('editor_ids', $legacyParamResponse['filter']);
    }

    public function test_archived_option_id_remains_valid_for_historical_filter_requests(): void
    {
        DB::table('options')->insert([
            'id' => 'app:99',
            'key' => 'app',
            'label' => 'Arsip App',
            'semantic' => '',
            'sort' => 99,
            'archived' => true,
            'category' => 'Arsip App',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contentId = $this->insertContent([
            'title' => 'Konten app arsip',
            'app' => 'app:99',
        ]);

        $this->actingAs($this->admin)
            ->getJson(self::TEST_FILTER_ROUTE.'?month=2026-11&apps[]=app:99')
            ->assertOk()
            ->assertJsonPath('data.filter.apps', ['app:99'])
            ->assertJsonPath('data.items', [$contentId]);
    }

    public function test_repository_rejects_unsupported_date_columns(): void
    {
        $repository = app(CreativeDeskDashboardRepository::class);
        $filter = CreativeDeskDashboardFilter::month('2026-11');

        $this->expectException(InvalidArgumentException::class);
        $repository->contentsQuery($filter, dateColumn: 'invalid_column');
    }

    public function test_repository_rejects_unsupported_kpi_date_column(): void
    {
        $repository = app(CreativeDeskDashboardRepository::class);
        $filter = CreativeDeskDashboardFilter::month('2026-11');

        $this->expectException(InvalidArgumentException::class);
        $repository->kpisQuery($filter, dateColumn: 'invalid_column');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-11-15',
            'upload_date' => '2026-11-20',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->admin->id,
            'pic_account_id' => $this->employee->id,
            'pic_division_id' => Division::firstOrCreate(['code_division' => Division::CODE_CREATIVE], ['name' => 'Creative'])->id,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
