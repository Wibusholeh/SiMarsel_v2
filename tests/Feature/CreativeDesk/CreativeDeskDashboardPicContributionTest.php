<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreativeDeskDashboardPicContributionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/dashboard/pic-contributions';

    private Division $marketing;

    private Division $creative;

    private Account $actor;

    private Account $ayu;

    private Account $bima;

    private Account $citra;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);

        $this->marketing = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);

        $this->actor = $this->account('Nadia Marketing', 'nadia.mkt', $this->marketing);
        $this->ayu = $this->account('Ayu Creative', 'ayu.crt', $this->creative);
        $this->bima = $this->account('Bima Creative', 'bima.crt', $this->creative);
        $this->citra = $this->account('Citra Marketing', 'citra.mkt', $this->marketing);
    }

    public function test_guest_gets_401_and_invalid_filter_gets_422(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();

        $this->actingAs($this->actor)
            ->getJson(self::ENDPOINT.'?month=2026-13&pic_ids[]=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month', 'pic_ids.0']);
    }

    public function test_empty_period_is_distinct_from_zero(): void
    {
        $this->actingAs($this->actor)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.is_empty', true)
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.summary', ['assigned_total' => 0, 'completed_total' => 0])
            ->assertJsonPath('data.data_limitations', [
                'contents_without_assignment_history_count' => 0,
                'invalid_assignment_event_count' => 0,
            ]);

        // A PIC assigned in the period with nothing Posted yet shows completed_count 0, not an empty list.
        $content = $this->content($this->ayu, $this->creative);
        $this->assignPic($content, $this->creative, $this->bima);

        $items = $this->fetch('?month=2026-12')['items'];
        $this->assertCount(1, $items);
        $this->assertSame([$this->bima->id, 1, 0], [$items[0]['account_id'], $items[0]['assigned_count'], $items[0]['completed_count']]);
    }

    public function test_assignment_history_from_patch_pic_keeps_credit_on_earlier_pics_and_dedupes_repeats(): void
    {
        $content = $this->content($this->ayu, $this->creative, ['upload_date' => '2026-12-20']);

        // Created with Ayu but no assignment event: reported, not counted.
        $before = $this->fetch('?month=2026-12');
        $this->assertSame([], $before['items']);
        $this->assertSame(1, $before['data_limitations']['contents_without_assignment_history_count']);

        // Ayu -> Bima -> Citra (Marketing) -> Bima in the same month.
        $this->assignPic($content, $this->creative, $this->bima);
        $this->assignPic($content, $this->marketing, $this->citra);
        $this->assignPic($content, $this->creative, $this->bima);

        $data = $this->fetch('?month=2026-12');
        $byAccount = collect($data['items'])->keyBy('account_id');

        // Bima assigned twice to the same content: one assignment. Citra keeps her assignment after the reassignment.
        $this->assertSame(1, $byAccount[$this->bima->id]['assigned_count']);
        $this->assertSame(1, $byAccount[$this->citra->id]['assigned_count']);
        $this->assertFalse($byAccount->has($this->ayu->id));
        $this->assertSame(2, $data['summary']['assigned_total']);
        $this->assertSame(0, $data['data_limitations']['contents_without_assignment_history_count']);

        // pic_ids filters on the assigned account, so Citra's past assignment is still visible.
        $citraOnly = $this->fetch('?month=2026-12&pic_ids[]='.$this->citra->id);
        $this->assertSame([$this->citra->id], array_column($citraOnly['items'], 'account_id'));

        // Assignments made in December do not leak into January.
        $this->assertTrue($this->fetch('?month=2027-01')['is_empty']);
    }

    public function test_completed_counts_posted_contents_on_upload_date_for_current_pic_only(): void
    {
        $posted = $this->content($this->ayu, $this->creative, ['upload_date' => '2026-12-05', 'production_status' => 'creative:6']);
        $this->postContent($posted);

        // Ready (not Posted) is not completed.
        $this->content($this->ayu, $this->creative, ['upload_date' => '2026-12-06', 'production_status' => 'creative:6']);
        $postedNextMonth = $this->content($this->ayu, $this->creative, ['upload_date' => '2027-01-03', 'production_status' => 'creative:6']);
        $this->postContent($postedNextMonth);

        $byAccount = collect($this->fetch('?month=2026-12')['items'])->keyBy('account_id');
        $this->assertSame(1, $byAccount[$this->ayu->id]['completed_count']);
        $this->assertSame(0, $byAccount[$this->ayu->id]['assigned_count']);

        // Revision -> new PIC -> Posted moves the completion credit to the new PIC.
        $this->setStatus($posted, 'creative:5');
        $this->assignPic($posted, $this->creative, $this->bima);
        $this->postContent($posted);

        $byAccount = collect($this->fetch('?month=2026-12')['items'])->keyBy('account_id');
        $this->assertFalse($byAccount->has($this->ayu->id));
        $this->assertSame(1, $byAccount[$this->bima->id]['completed_count']);
        $this->assertSame(1, $byAccount[$this->bima->id]['assigned_count']);
    }

    public function test_division_comes_from_content_for_both_metrics_and_inactive_pics_stay_visible(): void
    {
        $content = $this->content($this->ayu, $this->creative, ['upload_date' => '2026-12-10', 'production_status' => 'creative:6']);
        $this->assignPic($content, $this->creative, $this->bima);
        $this->postContent($content);

        // Bima later moves to Marketing and is deactivated; the content stays credited to Creative.
        $this->bima->update(['division_id' => $this->marketing->id, 'is_active' => false]);

        $creativeOnly = $this->fetch('?month=2026-12&division_ids[]='.$this->creative->id);
        $this->assertCount(1, $creativeOnly['items']);
        $this->assertSame($this->bima->id, $creativeOnly['items'][0]['account_id']);
        $this->assertFalse($creativeOnly['items'][0]['is_active']);
        $this->assertSame('CRT', $creativeOnly['items'][0]['division']['code_division']);
        $this->assertSame(1, $creativeOnly['items'][0]['assigned_count']);
        $this->assertSame(1, $creativeOnly['items'][0]['completed_count']);

        $this->assertTrue($this->fetch('?month=2026-12&division_ids[]='.$this->marketing->id)['is_empty']);
    }

    public function test_apps_filter_and_invalid_assignment_events_are_reported_not_credited(): void
    {
        $content = $this->content($this->ayu, $this->creative, ['app' => 'app:1']);
        $this->assignPic($content, $this->creative, $this->bima);
        $other = $this->content($this->ayu, $this->creative, ['app' => 'app:2']);
        $this->assignPic($other, $this->marketing, $this->citra);

        foreach (['abc', '999999'] as $badTarget) {
            DB::table('events')->insert([
                'content_id' => $content->id,
                'user_id' => $this->actor->id,
                'field' => 'pic_account_id',
                'from_value' => (string) $this->bima->id,
                'to_value' => $badTarget,
                'reason' => null,
                'at' => '2026-12-08 09:00:00',
            ]);
        }

        $data = $this->fetch('?month=2026-12&apps[]=app:1');
        $this->assertSame([$this->bima->id], array_column($data['items'], 'account_id'));
        $this->assertSame(2, $data['data_limitations']['invalid_assignment_event_count']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $query): array
    {
        return $this->actingAs($this->actor)->getJson(self::ENDPOINT.$query)->assertOk()->json('data');
    }

    private function assignPic(Content $content, Division $division, Account $pic): void
    {
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $division->id,
                'pic_account_id' => $pic->id,
            ])
            ->assertOk();
    }

    private function setStatus(Content $content, string $status): void
    {
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", ['production_status' => $status])
            ->assertOk();
    }

    private function postContent(Content $content): void
    {
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-09',
            ])
            ->assertOk();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function content(Account $pic, Division $division, array $overrides = []): Content
    {
        return Content::factory()->create([
            'upload_date' => '2026-12-15',
            'pic_account_id' => $pic->id,
            'pic_division_id' => $division->id,
            ...$overrides,
        ]);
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
