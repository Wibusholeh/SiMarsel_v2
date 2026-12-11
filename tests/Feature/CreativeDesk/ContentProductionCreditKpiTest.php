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
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentProductionCreditKpiTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketingDivision;

    private Division $creativeDivision;

    private Division $otherDivision;

    private Account $marketingActor;

    private Account $creativePicOne;

    private Account $creativePicTwo;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->marketingDivision = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->creativeDivision = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->otherDivision = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->marketingActor = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativePicOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Ayu Creative',
            'username' => 'ayu.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativePicTwo = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Bima Creative',
            'username' => 'bima.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_review_example_credits_posted_content_to_deadline_month_and_revokes_on_revision(): void
    {
        // (a) Ayu Posted -> 1 Ayu credit; Revision -> revoked; change PIC to Bima (200); Posted -> 1 Bima credit, calendar remains 1.
        $this->travelTo(CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-11-30',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:4',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk();

        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 14, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->creativePicOne->id)
            ->assertJsonPath('data.pic_division_id', $this->creativeDivision->id);

        $nov = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $nov['calendar']['realization']);
        $this->assertCount(1, $nov['individual']);
        $this->assertSame($this->creativePicOne->id, $nov['individual'][0]['account_id']);
        $this->assertSame('creative', $nov['individual'][0]['kpi_type']);
        $this->assertSame(1, $nov['individual'][0]['realization']);

        $dec = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $dec['calendar']['realization']);
        $this->assertSame([], $dec['individual']);

        // Roll back from Posted to Revision -> Ayu's November credit revoked and PIC unlocked.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])
            ->assertOk();

        $novAfterRevision = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $novAfterRevision['calendar']['realization']);
        $this->assertSame([], $novAfterRevision['individual']);

        // Change PIC to Bima while in Revision (200), then post again -> Bima gets 1 credit, calendar stays 1.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])
            ->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk();

        $novAfterRepost = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $novAfterRepost['calendar']['realization']);
        $this->assertCount(1, $novAfterRepost['individual']);
        $this->assertSame($this->creativePicTwo->id, $novAfterRepost['individual'][0]['account_id']);
        $this->assertSame(1, $novAfterRepost['individual'][0]['realization']);
    }

    public function test_changing_pic_or_pic_division_while_posted_is_rejected_with_422(): void
    {
        // (b) Changing pic_account_id or pic_division_id while Posted returns 422 and keeps data + events unchanged.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 11, 0, 0, 'Asia/Jakarta'));

        $contentWithPic = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:7',
            'published_date' => '2026-12-05',
        ]);

        // Change pic_account_id only (same division) -> 422.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$contentWithPic->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'pic_account_id' => 'PIC Produksi dan divisi PIC tidak dapat diubah saat konten berstatus Posted. Ubah status ke Revision terlebih dahulu.',
            ]);

        // Change both division and account -> 422.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$contentWithPic->id}/pic", [
                'pic_division_id' => $this->marketingDivision->id,
                'pic_account_id' => $this->marketingActor->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_account_id']);

        $fresh = $contentWithPic->fresh();
        $this->assertSame($this->creativeDivision->id, $fresh->pic_division_id);
        $this->assertSame($this->creativePicOne->id, $fresh->pic_account_id);
        $this->assertSame(0, ContentEvent::where('content_id', $contentWithPic->id)->count());
    }

    public function test_resubmitting_same_pic_and_division_while_posted_is_noop_200(): void
    {
        // (c) Resending identical pic_division_id and pic_account_id while Posted succeeds (200) without events.
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:7',
            'published_date' => '2026-12-05',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicOne->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.pic_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.pic_account_id', $this->creativePicOne->id);

        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }

    public function test_changing_pic_while_ready_is_allowed_200(): void
    {
        // (d) Ready (creative:6, not yet Posted) still permits PIC reassignment.
        $content = Content::factory()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->creativePicTwo->id);

        $this->assertSame($this->creativePicTwo->id, $content->fresh()->pic_account_id);
        $this->assertSame(1, ContentEvent::where('content_id', $content->id)->where('field', 'pic_account_id')->count());
    }

    public function test_changing_pic_on_archived_posted_content_returns_422_archived_error(): void
    {
        // (e) Archived Posted content returns the archived 422 message before the Posted PIC lock check.
        $archivedPosted = Content::factory()->archived()->create([
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:7',
            'published_date' => '2026-12-05',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$archivedPosted->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame($this->creativePicOne->id, $archivedPosted->fresh()->pic_account_id);
        $this->assertSame(0, ContentEvent::where('content_id', $archivedPosted->id)->count());
    }

    public function test_ready_status_does_not_grant_kpi_credit(): void
    {
        // (f.1) Ready grants zero KPI credit.
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:4',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:6',
            ])
            ->assertOk();

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $kpi['calendar']['realization']);
        $this->assertSame([], $kpi['individual']);
    }

    public function test_updating_deadline_month_moves_kpi_credit_to_new_deadline_month(): void
    {
        // (f.2) Moving upload_date from November to December via PATCH /deadline shifts KPI realization to December.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-11-28',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-08',
                'reason' => 'Jadwal tayang digeser ke Desember',
            ])->assertOk();

        $nov = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $nov['calendar']['realization']);
        $this->assertSame([], $nov['individual']);

        $dec = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $dec['calendar']['realization']);
        $this->assertCount(1, $dec['individual']);
        $this->assertSame(1, $dec['individual'][0]['realization']);
    }

    public function test_archiving_posted_content_preserves_kpi_credit(): void
    {
        // (f.3) Archiving a Posted content does not remove calendar or individual KPI realization.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        Content::whereKey($content->id)->update(['archived' => true]);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame($this->creativePicOne->id, $kpi['individual'][0]['account_id']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);
    }

    public function test_correcting_published_date_while_posted_preserves_kpi_realization(): void
    {
        // (f.4) Correcting published_date while already Posted preserves realization without duplicating credit.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->creativePicOne->id)
            ->assertJsonPath('data.pic_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.published_date', '2026-12-04');

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame($this->creativePicOne->id, $kpi['individual'][0]['account_id']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);
    }

    public function test_marketing_and_creative_pics_are_credited_equally_by_content_pic_division(): void
    {
        // (g) Marketing and Creative PICs follow the same rule; kpi_type follows content pic_division_id even after account transfer.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $mktContent = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->marketingDivision->id,
            'pic_account_id' => $this->marketingActor->id,
            'production_status' => 'creative:6',
        ]);

        $crtContent = Content::factory()->create([
            'upload_date' => '2026-12-11',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        foreach ([$mktContent, $crtContent] as $item) {
            $this->actingAs($this->marketingActor)
                ->patchJson("/api/creative-desk/contents/{$item->id}/production-status", [
                    'production_status' => 'creative:7',
                    'published_date' => '2026-12-04',
                ])->assertOk();
        }

        // Move both accounts to Operations after Posting; content pic_division_id preserves their KPI types.
        $this->marketingActor->update(['division_id' => $this->otherDivision->id]);
        $this->creativePicOne->update(['division_id' => $this->otherDivision->id]);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data.individual');

        $byAccount = collect($kpi)->keyBy('account_id');
        $this->assertSame('marketing', $byAccount[$this->marketingActor->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->marketingActor->id]['realization']);
        $this->assertSame('creative', $byAccount[$this->creativePicOne->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->creativePicOne->id]['realization']);
    }

    public function test_kpi_pic_ids_and_division_ids_filters_use_content_pic_columns(): void
    {
        // (i) pic_ids[] & division_ids[] filter realization by contents.pic_account_id / contents.pic_division_id.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        $byOtherPic = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePicTwo->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $byOtherPic);

        // Filtering by content PIC + division returns the realization, even if the account later moves divisions.
        $this->creativePicOne->update(['division_id' => $this->otherDivision->id]);

        $byPicAndDivision = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePicOne->id.'&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $byPicAndDivision['individual']);
        $this->assertSame($this->creativePicOne->id, $byPicAndDivision['individual'][0]['account_id']);
        $this->assertSame(1, $byPicAndDivision['individual'][0]['realization']);
        $this->assertCount(1, $byPicAndDivision['divisions']);
        $this->assertSame($this->creativeDivision->id, $byPicAndDivision['divisions'][0]['division']['id']);
        $this->assertSame(1, $byPicAndDivision['divisions'][0]['realization']);
    }

    public function test_contents_schema_has_no_credit_snapshot_columns_and_writes_no_credit_events(): void
    {
        // (j) contents has no credited_* columns and Posted <-> Revision cycles never log credited_account_id events.
        $this->assertFalse(Schema::hasColumn('contents', 'credited_account_id'));
        $this->assertFalse(Schema::hasColumn('contents', 'credited_division_id'));

        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 9, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-12',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'production_status' => 'creative:6',
        ]);

        $postedData = $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->json('data');

        $this->assertArrayNotHasKey('credited_account_id', $postedData);
        $this->assertArrayNotHasKey('credited_division_id', $postedData);
        $this->assertArrayNotHasKey('credited_account', $postedData);
        $this->assertArrayNotHasKey('credited_division', $postedData);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:5',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/production-status", [
                'production_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->where('field', 'credited_account_id')->count());
        $this->assertSame(3, ContentEvent::where('content_id', $content->id)->where('field', 'production_status')->count());

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);
    }
}
