<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreativeDeskDashboardProductionQueueTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/dashboard/production-queue';

    private Account $admin;

    private Division $creative;

    private Division $marketing;

    private Account $picActive;

    private Account $picInactive;

    private Account $marketingStaff;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $this->creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->picActive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picInactive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Sinta Eks Creative',
            'username' => 'sinta.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $this->marketingStaff = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Ayu Marketing',
            'username' => 'ayu.mkt',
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

    public function test_empty_dataset_returns_200_with_five_zero_groups_and_zero_totals(): void
    {
        $this->actingAs($this->picActive)
            ->getJson(self::ENDPOINT.'?month=2026-08')
            ->assertOk()
            ->assertJsonPath('data.date_basis', 'upload_date')
            ->assertJsonPath('data.date_basis_fallback', 'created_date')
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 0)
            ->assertJsonPath('data.groups', [
                ['key' => 'script', 'label' => 'Script', 'count' => 0, 'criteria' => ['creative_semantic' => ['Script']]],
                ['key' => 'editing', 'label' => 'Editing', 'count' => 0, 'criteria' => ['creative_semantic' => ['Execution', 'Editing']]],
                ['key' => 'qc', 'label' => 'QC', 'count' => 0, 'criteria' => ['creative_semantic' => ['QC']]],
                ['key' => 'revision', 'label' => 'Revision', 'count' => 0, 'criteria' => ['creative_semantic' => ['Revision']]],
                ['key' => 'upload', 'label' => 'Ready', 'count' => 0, 'criteria' => ['creative_semantic' => ['Ready']]],
            ]);
    }

    public function test_groups_all_five_stages_mutually_exclusively_and_excludes_posted_published_and_archived(): void
    {
        // Script (creative:1), including null upload_date.
        $this->insertContent([
            'title' => 'Script tanpa deadline',
            'upload_date' => null,
            'production_status' => 'creative:1',
        ]);

        // Editing group combines Shooting (creative:2) and Editing (creative:3); talent_status is ignored.
        $this->insertContent([
            'title' => 'Video tahap syuting',
            'type' => 'Video',
            'talent_status' => 'talent:1',
            'production_status' => 'creative:2',
        ]);
        $this->insertContent([
            'title' => 'Carousel tahap editing',
            'type' => 'Carousel',
            'talent_status' => null,
            'production_status' => 'creative:3',
        ]);

        // QC (creative:4).
        $qcContentId = $this->insertContent([
            'title' => 'Menunggu QC',
            'production_status' => 'creative:4',
        ]);

        // Multiple events on one content must not duplicate its queue count.
        DB::table('events')->insert([
            [
                'content_id' => $qcContentId,
                'user_id' => $this->marketingStaff->id,
                'field' => 'production_status',
                'from_value' => 'creative:1',
                'to_value' => 'creative:3',
                'reason' => null,
                'at' => '2026-12-05 09:00:00',
            ],
            [
                'content_id' => $qcContentId,
                'user_id' => $this->picActive->id,
                'field' => 'production_status',
                'from_value' => 'creative:3',
                'to_value' => 'creative:4',
                'reason' => null,
                'at' => '2026-12-06 11:00:00',
            ],
        ]);

        // Revision (creative:5).
        $this->insertContent([
            'title' => 'Revision audio',
            'production_status' => 'creative:5',
        ]);
        $this->insertContent([
            'title' => 'Revision teks',
            'production_status' => 'creative:5',
        ]);

        // Ready (creative:6), unpublished (published_url/published_by alone do not exclude).
        $this->insertContent([
            'title' => 'Siap upload',
            'production_status' => 'creative:6',
            'published_date' => null,
            'published_url' => 'https://example.com/draft-preview',
            'published_by' => $this->admin->id,
        ]);

        // Excluded: Posted (creative:7) even when published_date is still null.
        $this->insertContent([
            'title' => 'Status sudah posted',
            'production_status' => 'creative:7',
            'published_date' => null,
        ]);

        // Excluded: Posted content with published_date filled and archived content.
        $this->insertContent([
            'title' => 'Sudah tayang dengan published_date',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-09',
        ]);
        $this->insertContent([
            'title' => 'Arsip aktif',
            'production_status' => 'creative:1',
            'archived' => true,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame('upload_date', $data['date_basis']);
        $this->assertSame('created_date', $data['date_basis_fallback']);
        $this->assertSame(7, $data['total']);
        $this->assertSame(7, $data['mapped_total']);
        $this->assertSame(0, $data['unmapped_count']);
        $this->assertSame([
            'script' => 1,
            'editing' => 2,
            'qc' => 1,
            'revision' => 2,
            'upload' => 1,
        ], array_column($data['groups'], 'count', 'key'));

        foreach ($data['groups'] as $group) {
            $this->assertArrayNotHasKey('percentage', $group);
            $this->assertIsArray($group['criteria']['creative_semantic']);
        }
    }

    public function test_production_queue_follows_posted_status_semantic_regardless_of_published_date(): void
    {
        // (g) Revision (creative:5) with stored published_date enters revision group.
        $this->insertContent([
            'title' => 'Revision pernah posted',
            'production_status' => 'creative:5',
            'published_date' => '2026-12-09',
        ]);

        // (h) Ready (creative:6) with stored published_date enters upload group (label Ready).
        $this->insertContent([
            'title' => 'Ready pernah posted',
            'production_status' => 'creative:6',
            'published_date' => '2026-12-09',
        ]);

        // (i) Posted (creative:7), both with published_date filled and null, is excluded.
        $this->insertContent([
            'title' => 'Posted normal',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-09',
        ]);
        $this->insertContent([
            'title' => 'Posted legacy tanpa published_date',
            'production_status' => 'creative:7',
            'published_date' => null,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $data['total']);
        $this->assertSame(2, $data['mapped_total']);
        $this->assertSame(0, $data['unmapped_count']);
        $this->assertSame([
            'script' => 0,
            'editing' => 0,
            'qc' => 0,
            'revision' => 1,
            'upload' => 1,
        ], array_column($data['groups'], 'count', 'key'));

        // (j) Posted exclusion depends on options.semantic='Posted', not options.label.
        DB::table('options')->where('id', 'creative:7')->update(['label' => 'Live Custom']);

        $afterLabelRename = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $afterLabelRename['total']);
        $this->assertSame([
            'script' => 0,
            'editing' => 0,
            'qc' => 0,
            'revision' => 1,
            'upload' => 1,
        ], array_column($afterLabelRename['groups'], 'count', 'key'));
    }

    public function test_unknown_creative_semantic_goes_to_unmapped_without_forcing_into_buckets(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:hold',
            'key' => 'creative',
            'label' => 'Hold',
            'semantic' => 'Hold',
            'sort' => 99,
            'archived' => false,
            'category' => 'Hold',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->insertContent(['production_status' => 'creative:hold']);
        $this->insertContent(['production_status' => 'creative:hold']);
        $this->insertContent(['production_status' => 'creative:1']);
        // Posted is excluded, not counted as unmapped.
        $this->insertContent(['production_status' => 'creative:7']);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(3, $data['total']);
        $this->assertSame(1, $data['mapped_total']);
        $this->assertSame(2, $data['unmapped_count']);
        $this->assertSame([
            'script' => 1,
            'editing' => 0,
            'qc' => 0,
            'revision' => 0,
            'upload' => 0,
        ], array_column($data['groups'], 'count', 'key'));
    }

    public function test_resolves_custom_option_ids_by_semantic_instead_of_hardcoded_ids(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:custom_rev',
            'key' => 'creative',
            'label' => 'Revision Custom',
            'semantic' => 'Revision',
            'sort' => 90,
            'archived' => false,
            'category' => 'Custom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->insertContent([
            'production_status' => 'creative:custom_rev',
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['mapped_total']);
        $this->assertSame(0, $data['unmapped_count']);
        $this->assertSame(1, array_column($data['groups'], 'count', 'key')['revision']);
    }

    public function test_applies_upload_date_period_with_created_date_fallback_and_shared_filters_while_retaining_inactive_pics(): void
    {
        // Case 1: upload_date inside Dec, created_date in Nov -> INCLUDED (Editing via Shooting).
        $this->insertContent([
            'title' => 'Backlog Nov deadline Des',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-12-03',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:2',
            'pic_account_id' => $this->picInactive->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Case 2: upload_date outside Dec (Nov 30), created_date inside Dec -> EXCLUDED.
        $this->insertContent([
            'title' => 'Upload Nov created Des',
            'created_date' => '2026-12-02',
            'upload_date' => '2026-11-30',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:3',
            'pic_account_id' => $this->picActive->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Case 3: upload_date NULL, created_date inside Dec -> INCLUDED (enters Script).
        $this->insertContent([
            'title' => 'Script tanpa deadline dibuat Des',
            'created_date' => '2026-12-02',
            'upload_date' => null,
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
        ]);

        // Case 4: upload_date NULL, created_date outside Dec (Nov 28) -> EXCLUDED.
        $this->insertContent([
            'title' => 'Script tanpa deadline dibuat Nov',
            'created_date' => '2026-11-28',
            'upload_date' => null,
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
        ]);

        // Upper inclusive boundary: upload_date on last day of Dec (Dec 31) -> INCLUDED (QC).
        $this->insertContent([
            'title' => 'Batas akhir Des',
            'created_date' => '2026-12-10',
            'upload_date' => '2026-12-31',
            'app' => 'app:2',
            'type' => 'Carousel',
            'production_status' => 'creative:4',
            'pic_account_id' => $this->picActive->id,
            'pic_division_id' => $this->creative->id,
        ]);

        // Exclusive boundary: upload_date on first day of next month (Jan 1) -> EXCLUDED.
        $this->insertContent([
            'title' => 'Batas awal Jan',
            'created_date' => '2026-12-20',
            'upload_date' => '2027-01-01',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:4',
            'pic_account_id' => $this->picActive->id,
            'pic_division_id' => $this->creative->id,
        ]);

        $defaultCurrentMonth = $this->actingAs($this->admin)->getJson(self::ENDPOINT)->assertOk()->json('data');
        $this->assertSame('current_month', $defaultCurrentMonth['filter']['mode']);
        $this->assertSame('upload_date', $defaultCurrentMonth['date_basis']);
        $this->assertSame('created_date', $defaultCurrentMonth['date_basis_fallback']);
        $this->assertSame(3, $defaultCurrentMonth['total']);

        $decAll = $this->actingAs($this->admin)->getJson(self::ENDPOINT.'?month=2026-12')->assertOk()->json('data');
        $this->assertSame(3, $decAll['total']);
        $this->assertSame(
            ['script' => 1, 'editing' => 1, 'qc' => 1, 'revision' => 0, 'upload' => 0],
            array_column($decAll['groups'], 'count', 'key'),
        );

        // Custom range 2026-12-01..2026-12-15 matches Dec 3 upload_date (Editing) and Dec 2 fallback (Script), excludes Dec 31.
        $customRange = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?date_from=2026-12-01&date_to=2026-12-15')
            ->assertOk()
            ->json('data');
        $this->assertSame('date_range', $customRange['filter']['mode']);
        $this->assertSame(2, $customRange['total']);
        $this->assertSame(
            ['script' => 1, 'editing' => 1, 'qc' => 0, 'revision' => 0, 'upload' => 0],
            array_column($customRange['groups'], 'count', 'key'),
        );

        // Filter apps[] + types[] + pic_ids[] (inactive account retained).
        $filtered = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&pic_ids[]='.$this->picInactive->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $filtered['total']);
        $this->assertSame(
            ['script' => 0, 'editing' => 1, 'qc' => 0, 'revision' => 0, 'upload' => 0],
            array_column($filtered['groups'], 'count', 'key'),
        );

        // Filter statuses[] = creative:4 + division_ids[] = CRT -> only Dec 31 QC row matches.
        $byStatusAndDivision = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&statuses[]=creative:4&division_ids[]='.$this->creative->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $byStatusAndDivision['total']);
        $this->assertSame(
            ['script' => 0, 'editing' => 0, 'qc' => 1, 'revision' => 0, 'upload' => 0],
            array_column($byStatusAndDivision['groups'], 'count', 'key'),
        );
    }

    public function test_endpoint_counts_match_direct_sql_query_for_same_filters(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:hold',
            'key' => 'creative',
            'label' => 'Hold',
            'semantic' => 'Hold',
            'sort' => 99,
            'archived' => false,
            'category' => 'Hold',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = [
            // Fallback NULL upload_date with Dec created_date -> Script.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-02', 'upload_date' => null, 'production_status' => 'creative:1', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Backlog Nov created_date with Dec upload_date -> Editing (via Shooting).
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-11-25', 'upload_date' => '2026-12-03', 'production_status' => 'creative:2', 'pic_account_id' => $this->picInactive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Editing.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-08', 'production_status' => 'creative:3', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // QC.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-10', 'production_status' => 'creative:4', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Revision.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-12', 'production_status' => 'creative:5', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Ready.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'production_status' => 'creative:6', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Excluded: Posted.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'production_status' => 'creative:7', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Unmapped anomaly.
            ['app' => 'app:1', 'type' => 'Video', 'production_status' => 'creative:hold', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Excluded: upload_date in Nov even though created_date in Dec.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-05', 'upload_date' => '2026-11-30', 'production_status' => 'creative:2', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Excluded: upload_date NULL and created_date in Nov.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-11-28', 'upload_date' => null, 'production_status' => 'creative:1', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
            // Excluded: Posted and archived.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'production_status' => 'creative:7', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => '2026-12-09', 'archived' => false],
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'production_status' => 'creative:1', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => true],
            // Excluded by app/type filter.
            ['app' => 'app:2', 'type' => 'Carousel', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'production_status' => 'creative:1', 'pic_account_id' => $this->picActive->id, 'pic_division_id' => $this->creative->id, 'published_date' => null, 'archived' => false],
        ];

        foreach ($rows as $i => $row) {
            $this->insertContent(array_merge(['title' => 'Queue SQL #'.$i], $row));
        }

        $query = '?month=2026-12&apps[]=app:1&types[]=Video&division_ids[]='.$this->creative->id;
        $api = $this->actingAs($this->admin)->getJson(self::ENDPOINT.$query)->assertOk()->json('data');

        $sql = DB::selectOne(
            "SELECT
                COUNT(DISTINCT c.id) AS total,
                COALESCE(SUM(CASE WHEN oc.semantic = 'Script' THEN 1 ELSE 0 END), 0) AS script_cnt,
                COALESCE(SUM(CASE WHEN oc.semantic IN ('Execution', 'Editing') THEN 1 ELSE 0 END), 0) AS editing_cnt,
                COALESCE(SUM(CASE WHEN oc.semantic = 'QC' THEN 1 ELSE 0 END), 0) AS qc_cnt,
                COALESCE(SUM(CASE WHEN oc.semantic = 'Revision' THEN 1 ELSE 0 END), 0) AS revision_cnt,
                COALESCE(SUM(CASE WHEN oc.semantic = 'Ready' THEN 1 ELSE 0 END), 0) AS upload_cnt
            FROM contents c
            LEFT JOIN options oc ON oc.id = c.production_status AND oc.key = 'creative'
            WHERE c.archived = 0
              AND (oc.semantic IS NULL OR oc.semantic <> 'Posted')
              AND (
                  (c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01')
                  OR (c.upload_date IS NULL AND c.created_date >= '2026-12-01' AND c.created_date < '2027-01-01')
              )
              AND c.app = 'app:1'
              AND c.type = 'Video'
              AND c.pic_division_id = ?",
            [$this->creative->id],
        );

        $expectedGroups = [
            'script' => (int) $sql->script_cnt,
            'editing' => (int) $sql->editing_cnt,
            'qc' => (int) $sql->qc_cnt,
            'revision' => (int) $sql->revision_cnt,
            'upload' => (int) $sql->upload_cnt,
        ];

        $this->assertSame((int) $sql->total, $api['total']);
        $this->assertSame(array_sum($expectedGroups), $api['mapped_total']);
        $this->assertSame((int) $sql->total - array_sum($expectedGroups), $api['unmapped_count']);
        $this->assertSame($expectedGroups, array_column($api['groups'], 'count', 'key'));
    }

    public function test_division_filter_uses_content_pic_division_even_if_pic_account_moves_divisions(): void
    {
        // (j) Content assigned to Creative division stays in Creative production queue filter even if the PIC account moves to Marketing.
        $this->insertContent([
            'title' => 'Antrean Tetap Creative',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-12',
            'production_status' => 'creative:3',
            'pic_division_id' => $this->creative->id,
            'pic_account_id' => $this->picActive->id,
        ]);

        // Move the PIC account from Creative to Marketing after assignment.
        $this->picActive->update(['division_id' => $this->marketing->id]);

        $creativeQueue = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&division_ids[]='.$this->creative->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $creativeQueue['total']);

        $marketingQueue = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&division_ids[]='.$this->marketing->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $marketingQueue['total']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function test_reopened_production_reenters_queue_despite_retained_publication_date(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:revision_test', 'key' => 'creative', 'label' => 'Revision',
            'semantic' => 'Revision', 'sort' => 90, 'archived' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('options')->insert([
            'id' => 'creative:posted_test', 'key' => 'creative', 'label' => 'Posted',
            'semantic' => 'Posted', 'sort' => 91, 'archived' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = $this->insertContent([
            'production_status' => 'creative:posted_test', 'published_date' => '2026-12-02',
        ]);
        $endpoint = self::ENDPOINT.'?month=2026-12';
        $this->actingAs($this->admin)->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update(['production_status' => 'creative:revision_test']);
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.groups.3.count', 1);

        DB::table('contents')->where('id', $id)->update(['archived' => true]);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update(['archived' => false, 'upload_date' => '2026-11-30']);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update([
            'upload_date' => '2026-12-15', 'production_status' => 'creative:posted_test',
        ]);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_new_production_statuses_drive_queue_without_legacy_tuple_or_id_assumptions(): void
    {
        foreach (['Script', 'Execution', 'Editing', 'QC', 'Revision', 'Ready', 'Posted', 'Unknown'] as $semantic) {
            $id = 'creative:test_'.strtolower($semantic);
            DB::table('options')->insert([
                'id' => $id, 'key' => 'creative', 'label' => $semantic,
                'semantic' => $semantic, 'sort' => 90, 'archived' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->insertContent(['production_status' => $id]);
        }

        $data = $this->actingAs($this->admin)->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()->json('data');

        $this->assertSame(7, $data['total']);
        $this->assertSame(6, $data['mapped_total']);
        $this->assertSame(1, $data['unmapped_count']);
        $this->assertSame([1, 2, 1, 1, 1], array_column($data['groups'], 'count'));
        $this->assertSame(['Script', 'Editing', 'QC', 'Revision', 'Ready'], array_column($data['groups'], 'label'));
    }

    private function insertContent(array $overrides = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Antrean Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-15',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->marketingStaff->id,
            'pic_account_id' => $this->picActive->id,
            'pic_division_id' => $this->creative->id,
            'published_date' => null,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
