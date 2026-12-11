<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWorksheetFilterConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private Account $actor;

    private Account $ayu;

    private Account $bima;

    private Account $citra;

    private Division $creative;

    private Division $marketing;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);

        $this->creative = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->marketing = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->actor = $this->account('Nadia Marketing', 'nadia.mkt', $this->marketing);
        $this->ayu = $this->account('Ayu Creative', 'ayu.crt', $this->creative);
        $this->bima = $this->account('Bima Creative', 'bima.crt', $this->creative);
        $this->citra = $this->account('Citra Marketing', 'citra.mkt', $this->marketing);

        $this->seedContents();
        $this->actingAs($this->actor);
    }

    public function test_deadline_counts_match_worksheet_under_shared_dimension_filters(): void
    {
        $filters = [
            '',
            '&apps[]=app:1',
            '&types[]=Video',
            '&pic_ids[]='.$this->ayu->id,
            '&division_ids[]='.$this->creative->id,
            '&statuses[]=creative:1&statuses[]=creative:3',
            '&apps[]=app:1&types[]=Video&division_ids[]='.$this->creative->id.'&pic_ids[]='.$this->ayu->id,
        ];

        foreach ($filters as $filter) {
            $categories = $this->getJson('/api/creative-desk/dashboard/deadlines?month=2026-12'.$filter)
                ->assertOk()->json('data.categories');

            foreach ($categories as $category) {
                if ($category['deadline_to'] === null) {
                    $this->assertSame(0, $category['count'], "deadline {$category['key']} filter {$filter}");

                    continue;
                }

                $query = 'deadline='.$category['key'].'&date_to='.$category['deadline_to'].$filter;
                if ($category['deadline_from'] !== null) {
                    $query .= '&date_from='.$category['deadline_from'];
                }

                $this->assertSame(
                    $category['count'],
                    $this->worksheetTotal($query),
                    "deadline {$category['key']} filter {$filter}",
                );
            }
        }
    }

    public function test_queue_counts_match_worksheet_under_shared_dimension_filters(): void
    {
        $filters = [
            '',
            '&apps[]=app:2',
            '&types[]=Carousel',
            '&pic_ids[]='.$this->bima->id,
            '&division_ids[]='.$this->marketing->id,
            '&apps[]=app:1&types[]=Video&pic_ids[]='.$this->ayu->id.'&division_ids[]='.$this->creative->id,
        ];

        foreach ($filters as $filter) {
            $groups = $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12'.$filter)
                ->assertOk()->json('data.groups');

            foreach ($groups as $group) {
                $this->assertSame(
                    $group['count'],
                    $this->worksheetTotal('queue_group='.$group['key'].'&month=2026-12'.$filter),
                    "queue {$group['key']} filter {$filter}",
                );
            }
        }
    }

    public function test_pic_metric_drilldown_matches_contribution_counts(): void
    {
        // Arsip Posted: completed ikut, periode upload_date, bukan created_date.
        $archived = $this->content('Posted Arsip Ayu', '2026-12-03', 'creative:7', $this->ayu, $this->creative, ['created_date' => '2026-11-20', 'archived' => true, 'published_date' => '2026-12-03']);
        $this->assignEvent($archived, $this->ayu, '2026-12-03 09:00:00');
        // Upload November tapi ditugaskan Desember: assigned ikut, completed tidak.
        $novemberUpload = $this->content('Posted November Ayu', '2026-11-30', 'creative:7', $this->ayu, $this->marketing, ['created_date' => '2026-12-05', 'published_date' => '2026-11-30']);
        $this->assignEvent($novemberUpload, $this->ayu, '2026-12-05 09:00:00');
        // Dua event penugasan ke PIC yang sama tetap satu konten unik.
        $twice = $this->content('Ditugaskan Dua Kali', '2026-12-15', 'creative:1', $this->bima, $this->creative);
        $this->assignEvent($twice, $this->bima, '2026-11-30 23:59:59');
        $this->assignEvent($twice, $this->bima, '2026-12-01 00:00:00');
        $this->assignEvent($twice, $this->bima, '2026-12-20 09:00:00');
        // Event di batas akhir periode, PIC saat ini sudah orang lain.
        $boundary = $this->content('Batas Akhir Periode', '2026-12-15', 'creative:1', $this->citra, $this->marketing);
        $this->assignEvent($boundary, $this->ayu, '2026-12-31 23:59:59');

        $items = $this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data.items');
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            foreach (['assigned', 'completed'] as $metric) {
                $query = 'month=2026-12&pic_metric='.$metric
                    .'&pic_ids[]='.$item['account_id']
                    .'&division_ids[]='.$item['division']['id'];
                $this->assertSame($item[$metric.'_count'], $this->worksheetTotal($query), "{$metric} akun {$item['account_id']} divisi {$item['division']['id']}");
            }
        }

        // Tanpa pic_metric daftar Worksheet lama tetap hanya konten aktif.
        $this->assertNotContains('Posted Arsip Ayu', $this->worksheetTitles('month=2026-12&pic_ids[]='.$this->ayu->id));
        $this->assertContains('Posted Arsip Ayu', $this->worksheetTitles('month=2026-12&pic_metric=completed&pic_ids[]='.$this->ayu->id));
    }

    public function test_pic_metric_validation_and_conflicts(): void
    {
        $this->getJson('/api/creative-desk/contents?pic_metric=bogus')
            ->assertUnprocessable()->assertJsonValidationErrors('pic_metric');
        $this->getJson('/api/creative-desk/contents?pic_metric=assigned&deadline=overdue')
            ->assertUnprocessable()->assertJsonValidationErrors('pic_metric');
        $this->getJson('/api/creative-desk/contents?pic_metric=completed&queue_group=script')
            ->assertUnprocessable()->assertJsonValidationErrors('pic_metric');
    }

    public function test_assigned_contribution_keeps_past_pic_while_worksheet_filters_current_pic(): void
    {
        $content = Content::where('title', 'Reassign')->firstOrFail();
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketing->id,
                'pic_account_id' => $this->citra->id,
            ])->assertOk();
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creative->id,
                'pic_account_id' => $this->bima->id,
            ])->assertOk();

        $items = collect($this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data.items'));

        // Riwayat penugasan tetap mengkreditkan Citra walau PIC saat ini Bima.
        $this->assertSame(1, $items->where('account_id', $this->citra->id)->sum('assigned_count'));
        $this->assertSame(0, $this->worksheetTotal('month=2026-12&pic_ids[]='.$this->citra->id.'&types[]=Singlepost'));
        $this->assertSame(1, $this->worksheetTotal('month=2026-12&pic_metric=assigned&pic_ids[]='.$this->citra->id.'&division_ids[]='.$this->creative->id.'&types[]=Singlepost'));
        $this->assertSame(1, $this->worksheetTotal('month=2026-12&pic_ids[]='.$this->bima->id.'&types[]=Singlepost'));
    }

    public function test_inactive_account_history_stays_in_contribution_and_drilldown(): void
    {
        $inactive = $this->account('Dedi Nonaktif', 'dedi.crt', $this->creative);
        $inactive->update(['is_active' => false]);
        $content = $this->content('Posted Dedi Nonaktif', '2026-12-07', 'creative:7', $inactive, $this->creative, ['published_date' => '2026-12-07']);
        $this->assignEvent($content, $inactive, '2026-12-07 09:00:00');

        $item = collect($this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data.items'))
            ->firstWhere('account_id', $inactive->id);

        $this->assertNotNull($item);
        $this->assertFalse($item['is_active']);
        $this->assertSame(1, $item['assigned_count']);
        $this->assertSame(1, $item['completed_count']);
        foreach (['assigned', 'completed'] as $metric) {
            $query = 'month=2026-12&pic_metric='.$metric.'&pic_ids[]='.$inactive->id.'&division_ids[]='.$this->creative->id;
            $this->assertSame($item[$metric.'_count'], $this->worksheetTotal($query), $metric);
            $this->assertContains('Posted Dedi Nonaktif', $this->worksheetTitles($query), $metric);
        }
    }

    public function test_invalid_assignment_history_is_reported_not_credited(): void
    {
        $first = $this->content('Histori Invalid Satu', '2026-12-15', 'creative:1', $this->ayu, $this->creative);
        $second = $this->content('Histori Invalid Dua', '2026-12-16', 'creative:1', $this->ayu, $this->creative);
        $this->assignEvent($first, 'bukan-id-akun', '2026-12-05 09:00:00');
        $this->assignEvent($first, 999999, '2026-12-05 10:00:00');
        $this->assignEvent($first, 999999, '2026-12-06 10:00:00');
        $this->assignEvent($second, 999999, '2026-12-06 11:00:00');

        $data = $this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data');

        // Konten unik per to_value: bukan-id-akun pada satu konten, 999999 pada dua konten.
        $this->assertSame(3, $data['data_limitations']['invalid_assignment_event_count']);
        $this->assertNotContains(999999, collect($data['items'])->pluck('account_id')->all());
        $this->assertSame(0, collect($data['items'])->where('account_id', $this->ayu->id)->sum('assigned_count'));
        $this->getJson('/api/creative-desk/contents?month=2026-12&pic_metric=assigned&pic_ids[]=999999')
            ->assertUnprocessable();
    }

    public function test_empty_period_is_zero_everywhere(): void
    {
        $categories = collect($this->getJson('/api/creative-desk/dashboard/deadlines?month=2025-01')
            ->assertOk()->json('data.categories'))->keyBy('key');
        $this->assertSame(0, $categories['upcoming']['count']);
        $this->assertSame(0, $categories['due_today']['count']);
        // Overdue memang tidak dibatasi periode (SAV-56), jadi yang dibuktikan
        // konsistensinya dengan Worksheet, bukan nol.
        $this->assertSame(
            $categories['overdue']['count'],
            $this->worksheetTotal('deadline=overdue&date_to='.$categories['overdue']['deadline_to']),
        );

        $queue = $this->getJson('/api/creative-desk/dashboard/production-queue?month=2025-01')
            ->assertOk()->json('data');
        $this->assertSame(0, $queue['total']);
        $this->assertSame(0, collect($queue['groups'])->sum('count'));

        $contributions = $this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2025-01')
            ->assertOk()->json('data');
        $this->assertTrue($contributions['is_empty']);
        $this->assertSame([], $contributions['items']);
        $this->assertSame(['assigned_total' => 0, 'completed_total' => 0], $contributions['summary']);
        $this->assertSame(0, $contributions['data_limitations']['invalid_assignment_event_count']);

        $this->assertSame([], $this->worksheetTitles('month=2025-01'));
        foreach (['assigned', 'completed'] as $metric) {
            $this->assertSame(0, $this->worksheetTotal('month=2025-01&pic_metric='.$metric.'&pic_ids[]='.$this->ayu->id), $metric);
        }
    }

    private function seedContents(): void
    {
        $rows = [
            // title, upload_date, status, pic, division, app, type, extra
            ['Overdue Ayu', '2026-12-05', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', []],
            ['Overdue Bima', '2026-11-25', 'creative:3', $this->bima, $this->creative, 'app:1', 'Video', []],
            ['Overdue Posted', '2026-12-06', 'creative:7', $this->ayu, $this->creative, 'app:1', 'Video', ['published_date' => '2026-12-06']],
            ['Overdue Arsip', '2026-12-04', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', ['archived' => true]],
            ['Hari Ini', '2026-12-10', 'creative:3', $this->bima, $this->creative, 'app:2', 'Carousel', []],
            ['Upcoming Citra', '2026-12-12', 'creative:5', $this->citra, $this->marketing, 'app:1', 'Video', []],
            ['Upcoming Jauh', '2026-12-20', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', []],
            ['Antre QC', '2026-12-15', 'creative:4', $this->bima, $this->creative, 'app:2', 'Carousel', []],
            ['Siap Upload', '2026-12-16', 'creative:6', $this->citra, $this->marketing, 'app:1', 'Video', []],
            ['Posted Ayu', '2026-12-08', 'creative:7', $this->ayu, $this->creative, 'app:1', 'Video', ['published_date' => '2026-12-08']],
            ['Posted Citra', '2026-12-09', 'creative:7', $this->citra, $this->marketing, 'app:2', 'Carousel', ['published_date' => '2026-12-09']],
            ['Reassign', '2026-12-18', 'creative:2', $this->ayu, $this->creative, 'app:1', 'Singlepost', []],
        ];

        foreach ($rows as [$title, $uploadDate, $status, $pic, $division, $app, $type, $extra]) {
            Content::factory()->create([
                'title' => $title,
                'created_date' => $uploadDate,
                'upload_date' => $uploadDate,
                'production_status' => $status,
                'pic_account_id' => $pic->id,
                'pic_division_id' => $division->id,
                'app' => $app,
                'type' => $type,
                ...$extra,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function content(string $title, string $uploadDate, string $status, Account $pic, Division $division, array $extra = []): Content
    {
        return Content::factory()->create([
            'title' => $title,
            'created_date' => $uploadDate,
            'upload_date' => $uploadDate,
            'production_status' => $status,
            'pic_account_id' => $pic->id,
            'pic_division_id' => $division->id,
            'app' => 'app:1',
            'type' => 'Video',
            ...$extra,
        ]);
    }

    private function assignEvent(Content $content, Account|int|string $pic, string $at): void
    {
        ContentEvent::create([
            'content_id' => $content->id,
            'user_id' => $this->actor->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) ($pic instanceof Account ? $pic->id : $pic),
            'reason' => null,
            'at' => $at,
        ]);
    }

    /**
     * @return list<string>
     */
    private function worksheetTitles(string $query): array
    {
        return collect($this->actingAs($this->actor)
            ->getJson('/api/creative-desk/contents?per_page=100&'.$query)
            ->assertOk()->json('data'))
            ->pluck('title')->all();
    }

    private function worksheetTotal(string $query): int
    {
        return $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/contents?per_page=100&'.$query)
            ->assertOk()
            ->json('meta.total');
    }

    private function account(string $fullname, string $username, Division $division): Account
    {
        return Account::create([
            'role_id' => (int) Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'division_id' => $division->id,
            'fullname' => $fullname,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }
}
