<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorksheetContentTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/contents';

    private Account $user;

    private Account $picCreative;

    private Account $picMarketing;

    private Division $creativeDivision;

    private Division $marketingDivision;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $this->user = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picMarketing = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Raka Marketing',
            'username' => 'raka.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function picPayload(): array
    {
        return [
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->picCreative->id,
        ];
    }

    public function test_guest_receives_401_on_all_worksheet_endpoints(): void
    {
        $content = Content::factory()->create();

        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->getJson(self::ENDPOINT."/{$content->id}")->assertUnauthorized();
        $this->postJson(self::ENDPOINT, [])->assertUnauthorized();
        $this->patchJson(self::ENDPOINT."/{$content->id}", [])->assertUnauthorized();
    }

    public function test_index_returns_only_active_contents_without_duplication_and_supports_all_filters_and_pagination(): void
    {
        $c1 = Content::factory()->create([
            'title' => 'Video ASN Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'production_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
        ]);

        // Attach multiple events to verify list query never duplicates content rows.
        ContentEvent::factory()->count(4)->create([
            'content_id' => $c1->id,
            'user_id' => $this->user->id,
            'field' => 'production_status',
        ]);

        $c2 = Content::factory()->create([
            'title' => 'Carousel BUMN Desember',
            'app' => 'app:2',
            'type' => 'Carousel',
            'created_date' => '2026-12-06',
            'production_status' => 'creative:3',
            'pic_account_id' => $this->picMarketing->id,
            'pic_division_id' => $this->marketingDivision->id,
            'archived' => false,
        ]);

        $c3 = Content::factory()->create([
            'title' => 'Singlepost November',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'created_date' => '2026-11-20',
            'production_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
        ]);

        // Archived content must be excluded from list.
        Content::factory()->archived()->create([
            'title' => 'Konten Arsip Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'production_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $this->actingAs($this->user);

        // Default current_month (2026-12) returns c2 and c1 only (no archived, no Nov, no duplicates).
        $defaultList = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.date_basis', 'created_date')
            ->assertJsonPath('meta.filter.mode', 'current_month')
            ->assertJsonPath('meta.total', 2)
            ->json('data');

        $this->assertSame([$c2->id, $c1->id], array_column($defaultList, 'id'));

        // Filter apps[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Filter types[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&types[]=Carousel')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter statuses[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&statuses[]=creative:3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter pic_ids[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&pic_ids[]='.$this->picCreative->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Filter division_ids[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&division_ids[]='.$this->marketingDivision->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter month=2026-11.
        $this->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c3->id);

        // Filter custom date_from + date_to spanning Nov and Dec.
        $this->getJson(self::ENDPOINT.'?date_from=2026-11-15&date_to=2026-12-05')
            ->assertOk()
            ->assertJsonPath('meta.filter.mode', 'date_range')
            ->assertJsonCount(2, 'data');

        // Combined filters.
        $this->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&statuses[]=creative:1&pic_ids[]='.$this->picCreative->id.'&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Empty dataset returns 200 with [].
        $this->getJson(self::ENDPOINT.'?month=2026-08')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);

        // Pagination.
        $page1 = $this->getJson(self::ENDPOINT.'?month=2026-12&per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $page2 = $this->getJson(self::ENDPOINT.'?month=2026-12&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $this->assertSame([$c2->id, $c1->id], [$page1, $page2]);

        // Invalid parameters -> 422.
        $this->getJson(self::ENDPOINT.'?month=2026-12&date_from=2026-12-01&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter']);

        $this->getJson(self::ENDPOINT.'?apps[]=app:unknown&types[]=Reels&per_page=500&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0', 'types.0', 'per_page', 'page']);
    }

    public function test_show_returns_full_detail_with_relations_and_histories_including_archived_and_404_when_missing(): void
    {
        $content = Content::factory()->create([
            'title' => 'Detail Video Lengkap',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 12,
            'upload_date' => '2026-12-15',
            'talent_name' => 'talentName:1',
            'talent_status' => 'talent:2',
            'production_status' => 'creative:3',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'link' => 'https://drive.google.com/file/d/result-12/view',
            'link_at' => '2026-12-07 09:00:00',
            'sheet' => [
                'concept' => 'Vertikal 9:16',
                'stages' => [['id' => 'stage-1', 'label' => 'Hook', 'script' => 'Halo ASN']],
                'caption_tiktok' => 'Caption TT',
                'caption_instagram' => 'Caption IG',
            ],
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->user->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->picCreative->id,
            'reason' => null,
            'at' => '2026-12-07 08:00:00',
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->user->id,
            'field' => 'upload_date',
            'from_value' => '2026-12-12',
            'to_value' => '2026-12-15',
            'reason' => 'Geser jadwal produksi',
            'at' => '2026-12-07 08:30:00',
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->picCreative->id,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:3',
            'reason' => null,
            'at' => '2026-12-07 08:45:00',
        ]);

        $archived = Content::factory()->archived()->create(['title' => 'Konten Arsip Detail']);

        $this->actingAs($this->user);

        $this->getJson(self::ENDPOINT."/{$content->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $content->id)
            ->assertJsonPath('data.app_option.id', 'app:1')
            ->assertJsonPath('data.pic.fullname', 'Dimas Creative')
            ->assertJsonPath('data.pic.division.code_division', 'CRT')
            ->assertJsonPath('data.talent.id', 'talentName:1')
            ->assertJsonPath('data.talent_status_option.id', 'talent:2')
            ->assertJsonPath('data.production_status_option.id', 'creative:3')
            ->assertJsonPath('data.status_label', 'Status Produksi')
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/result-12/view')
            ->assertJsonPath('data.upload_date', '2026-12-15')
            ->assertJsonPath('data.sheet.concept', 'Vertikal 9:16')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonCount(1, 'data.deadline_history')
            ->assertJsonCount(1, 'data.production_status_history')
            ->assertJsonCount(0, 'data.published_date_history');

        // Archived content remains readable (200 OK).
        $this->getJson(self::ENDPOINT."/{$archived->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $archived->id)
            ->assertJsonPath('data.archived', true);

        $this->getJson(self::ENDPOINT.'/999999')
            ->assertNotFound();
    }

    public function test_detail_includes_published_date_history_for_corrections_and_keeps_existing_histories(): void
    {
        $content = Content::factory()->create(['production_status' => 'creative:6']);
        $patch = fn (array $payload) => $this->actingAs($this->user)
            ->patchJson(self::ENDPOINT."/{$content->id}/production-status", $payload)
            ->assertOk();

        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 10, 0, 0, 'Asia/Jakarta'));
        $patch(['production_status' => 'creative:7', 'published_date' => '2026-12-05']);

        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 11, 0, 0, 'Asia/Jakarta'));
        $patch(['production_status' => 'creative:7', 'published_date' => '2026-12-09']);

        $this->getJson(self::ENDPOINT."/{$content->id}")
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-12-09')
            ->assertJsonCount(2, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.field', 'published_date')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-05')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-09')
            ->assertJsonPath('data.published_date_history.0.user_id', $this->user->id)
            ->assertJsonPath('data.published_date_history.0.actor_fullname', 'Nadia Marketing')
            ->assertJsonPath('data.published_date_history.0.at', CarbonImmutable::create(2026, 12, 9, 11, 0, 0, 'Asia/Jakarta')->toIso8601String())
            ->assertJsonPath('data.published_date_history.1.from_value', null)
            ->assertJsonPath('data.published_date_history.1.to_value', '2026-12-05')
            ->assertJsonCount(1, 'data.production_status_history');

        $this->patchJson(self::ENDPOINT."/{$content->id}", ['title' => 'Judul Baru'])
            ->assertOk()
            ->assertJsonCount(2, 'data.published_date_history');
    }

    public function test_store_creates_video_carousel_and_singlepost_with_type_isolated_validation(): void
    {
        $this->actingAs($this->user);

        // 1. Video create (with talent_status and Video sheet).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Video Tips Belajar',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 1,
            'production_status' => 'creative:1',
            ...$this->picPayload(),
            'talent_status' => 'talent:1',
            'priority' => 'priority:2',
            'notes' => 'Catatan video',
            'sheet' => [
                'concept' => 'Tempo cepat 30 detik',
                'stages' => [
                    ['id' => 'stage-1', 'label' => 'Hook', 'script' => 'Mulai belajar', 'footage_mode' => 'link', 'footage_url' => 'https://drive.google.com/file/d/clip-1'],
                ],
                'caption_tiktok' => 'Caption TikTok',
                'caption_instagram' => 'Caption IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Video')
            ->assertJsonPath('data.type_no', 1)
            ->assertJsonPath('data.created_date', '2026-12-07')
            ->assertJsonPath('data.talent_status', 'talent:1')
            ->assertJsonPath('data.sheet.caption_tiktok', 'Caption TikTok');

        // 2. Carousel create (same type_no=1 allowed for different type; no talent_status required).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Carousel Ringkasan Materi',
            'app' => 'app:2',
            'type' => 'Carousel',
            'type_no' => 1,
            'production_status' => 'creative:1',
            ...$this->picPayload(),
            'sheet' => [
                'theme' => 'Infografis ringkas',
                'slides' => [
                    ['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Judul slide', 'visual_note' => 'Biru navy'],
                ],
                'caption_instagram' => 'Caption Carousel IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Carousel')
            ->assertJsonPath('data.type_no', 1)
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.sheet.theme', 'Infografis ringkas');

        // 3. Singlepost create (no talent_status, no stages/slides required).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Singlepost Pengumuman',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'type_no' => 1,
            'production_status' => 'creative:1',
            ...$this->picPayload(),
            'sheet' => [
                'reference' => 'https://example.com/ref',
                'visual_hook' => 'Jadwal terbaru',
                'image_direction' => 'Tipografi bersih',
                'body_cta' => 'Simpan postingan ini',
                'caption_instagram' => 'Caption Singlepost IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Singlepost')
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.sheet.visual_hook', 'Jadwal terbaru');
    }

    public function test_store_rejects_invalid_fields_cross_type_sheet_archived_options_duplicate_type_no_and_dedicated_fields(): void
    {
        Option::factory()->archived()->create([
            'id' => 'app:archived',
            'key' => 'app',
            'label' => 'App Arsip',
        ]);
        Option::factory()->archived()->create([
            'id' => 'creative:archived',
            'key' => 'creative',
            'label' => 'Status Arsip',
        ]);

        Content::factory()->create(['type' => 'Video', 'type_no' => 7]);

        $this->actingAs($this->user);

        // Missing required fields.
        $this->postJson(self::ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'app', 'type', 'pic_division_id', 'pic_account_id']);

        // Unknown type, archived options, duplicate (type, type_no).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Konten Gagal',
            'app' => 'app:archived',
            'type' => 'Reels',
            'production_status' => 'creative:archived',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['app', 'type', 'production_status']);

        $this->postJson(self::ENDPOINT, [
            'title' => 'Nomor Bentrok',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 7,
            'production_status' => 'creative:1',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_no']);

        // Carousel with a Video-only sheet key -> 422 (talent_status is allowed on every type).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Carousel Salah Field',
            'app' => 'app:1',
            'type' => 'Carousel',
            'production_status' => 'creative:1',
            'sheet' => ['caption_tiktok' => 'Tidak boleh di Carousel'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sheet'])
            ->assertJsonMissingValidationErrors(['talent_status']);

        // Dedicated-endpoint fields rejected on create -> 422.
        $this->postJson(self::ENDPOINT, [
            'title' => 'Konten Field Workflow',
            'app' => 'app:1',
            'type' => 'Video',
            'production_status' => 'creative:1',
            ...$this->picPayload(),
            'published_date' => '2026-12-01',
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/x',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date', 'talent_name', 'link']);

        $this->assertSame(1, Content::count());
    }

    public function test_update_modifies_only_payload_fields_and_protects_type_dedicated_fields_and_archived(): void
    {
        $content = Content::factory()->create([
            'title' => 'Judul Awal',
            'app' => 'app:1',
            'type' => 'Carousel',
            'type_no' => 5,
            'notes' => 'Catatan awal',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'upload_date' => '2026-12-20',
            'production_status' => 'creative:2',
            'sheet' => [
                'theme' => 'Tema awal',
                'slides' => [['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Awal']],
                'caption_instagram' => 'Caption awal',
            ],
        ]);

        $other = Content::factory()->create(['type' => 'Carousel', 'type_no' => 8]);
        $archived = Content::factory()->archived()->create(['title' => 'Arsip Tetap', 'type' => 'Video']);

        $this->actingAs($this->user);

        // Partial PATCH updates only title; notes, sheet, PIC, upload_date, production_status stay intact.
        $this->patchJson(self::ENDPOINT."/{$content->id}", [
            'title' => 'Judul Diperbarui',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul Diperbarui')
            ->assertJsonPath('data.notes', 'Catatan awal')
            ->assertJsonPath('data.sheet.theme', 'Tema awal')
            ->assertJsonPath('data.pic_account_id', $this->picCreative->id)
            ->assertJsonPath('data.upload_date', '2026-12-20')
            ->assertJsonPath('data.production_status', 'creative:2');

        // PUT with own type_no and valid Carousel sheet succeeds.
        $this->putJson(self::ENDPOINT."/{$content->id}", [
            'type_no' => 5,
            'notes' => 'Catatan baru',
            'sheet' => [
                'theme' => 'Tema baru',
                'slides' => [['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Baru']],
                'caption_instagram' => 'Caption baru',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Catatan baru')
            ->assertJsonPath('data.sheet.theme', 'Tema baru');

        // Rejects type change, duplicate type_no, cross-type sheet, and all dedicated-endpoint fields.
        $this->patchJson(self::ENDPOINT."/{$content->id}", [
            'type' => 'Video',
            'type_no' => $other->type_no,
            'pic_account_id' => $this->picMarketing->id,
            'pic_division_id' => $this->marketingDivision->id,
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/abc',
            'upload_date' => '2026-12-25',
            'production_status' => 'creative:4',
            'talent_status' => 'talent:1',
            'sheet' => ['stages' => []],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'type',
                'type_no',
                'pic_account_id',
                'pic_division_id',
                'talent_name',
                'link',
                'upload_date',
                'production_status',
                'talent_status',
                'sheet',
            ]);

        // Data unchanged after failed update.
        $this->assertSame('Judul Diperbarui', $content->fresh()->title);
        $this->assertSame('Tema baru', $content->fresh()->sheet['theme']);

        // Archived content is read-only (422) and data stays intact.
        $this->patchJson(self::ENDPOINT."/{$archived->id}", [
            'title' => 'Coba Ubah Arsip',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('Arsip Tetap', $archived->fresh()->title);
    }

    public function test_edit_konten_cannot_change_pic_of_posted_content_and_points_to_locked_pic_endpoint(): void
    {
        // Review SAV-55 point 2: PIC is only writable through PATCH /pic, which locks it while Posted.
        $content = Content::factory()->create([
            'type' => 'Video',
            'production_status' => 'creative:7',
            'published_date' => '2026-12-05',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $this->actingAs($this->user)
            ->patchJson(self::ENDPOINT."/{$content->id}", [
                'pic_account_id' => $this->picMarketing->id,
                'pic_division_id' => $this->marketingDivision->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pic_account_id.0', 'Field pic_account_id tidak dapat diubah lewat endpoint ini; gunakan PATCH /api/creative-desk/contents/{content}/pic.');

        $this->actingAs($this->user)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketingDivision->id,
                'pic_account_id' => $this->picMarketing->id,
            ])
            ->assertUnprocessable();

        $this->assertSame($this->picCreative->id, (int) $content->fresh()->pic_account_id);
        $this->assertSame($this->creativeDivision->id, (int) $content->fresh()->pic_division_id);
    }

    public function test_production_start_date_and_script_ready_at_follow_create_and_update(): void
    {
        $this->actingAs($this->user);
        $base = ['title' => 'Konten H-3', 'app' => 'app:1', 'type' => 'Video', ...$this->picPayload()];

        $id = $this->postJson(self::ENDPOINT, [...$base, 'production_start_date' => '2026-12-20'])
            ->assertCreated()
            ->assertJsonPath('data.production_start_date', '2026-12-20')
            ->assertJsonPath('data.script_due_date', '2026-12-17')
            ->assertJsonPath('data.script_late', false)
            ->json('data.id');

        // Starting in the Script stage: not ready yet.
        $this->assertNull(Content::find($id)->script_ready_at);

        $this->patchJson(self::ENDPOINT."/{$id}", ['production_start_date' => '2026-12-22'])
            ->assertOk()
            ->assertJsonPath('data.production_start_date', '2026-12-22');
        $this->assertNull(Content::find($id)->script_ready_at);

        // Created already past the Script stage (Execution): script_ready_at is stamped at creation (SAV-55 rule).
        $past = $this->postJson(self::ENDPOINT, [...$base, 'production_status' => 'creative:2'])
            ->assertCreated()
            ->json('data.id');
        $this->assertNotNull(Content::find($past)->script_ready_at);

        $this->patchJson(self::ENDPOINT."/{$id}", ['production_start_date' => '20-12-2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_start_date']);
    }

    public function test_store_rejects_ready_or_posted_initial_status(): void
    {
        foreach (['creative:6', 'creative:7'] as $status) {
            $this->actingAs($this->user)
                ->postJson(self::ENDPOINT, [
                    'title' => 'Langsung '.$status,
                    'app' => 'app:1',
                    'type' => 'Carousel',
                    'production_status' => $status,
                    ...$this->picPayload(),
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['production_status']);
        }

        $this->assertSame(0, Content::count());
    }

    public function test_store_allows_any_logged_in_account_and_still_blocks_guests(): void
    {
        $ops = Account::create([
            'role_id' => $this->user->role_id,
            'division_id' => Division::create(['code_division' => 'OPS', 'name' => 'Operasional'])->id,
            'fullname' => 'Ops Staff',
            'username' => 'ops.staff',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
        $payload = [
            'title' => 'Konten Ops',
            'app' => 'app:1',
            'type' => 'Carousel',
            ...$this->picPayload(),
        ];

        $this->postJson(self::ENDPOINT, $payload)->assertUnauthorized();
        $this->actingAs($ops)->postJson(self::ENDPOINT, $payload)->assertCreated();
        $this->actingAs($this->picCreative)->postJson(self::ENDPOINT, [...$payload, 'title' => 'Konten Creative'])->assertCreated();
    }

    public function test_store_defaults_production_status_by_master_semantic_leaves_status_talent_empty_and_blocks_ready_and_posted(): void
    {
        $this->actingAs($this->user);
        $base = ['title' => 'Default Status', 'app' => 'app:1', ...$this->picPayload()];

        $video = $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video'])
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:1')
            ->assertJsonPath('data.talent_status', null)
            ->json('data');
        $this->assertArrayNotHasKey('script_status', $video);
        $this->assertArrayNotHasKey('qc_status', $video);

        // Status Talent starts empty for every type.
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Carousel'])
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:1')
            ->assertJsonPath('data.talent_status', null);

        // Defaults come from the master semantic, not a fixed ID.
        Option::where('id', 'creative:1')->update(['archived' => true]);
        Option::where('id', 'creative:2')->update(['semantic' => 'Script']);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Singlepost'])
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:2');

        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video', 'production_status' => 'creative:7'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_status']);

        // A chosen Status Talent is stored for every content type.
        foreach (['Video', 'Carousel', 'Singlepost'] as $type) {
            $this->postJson(self::ENDPOINT, [...$base, 'type' => $type, 'talent_status' => 'talent:2'])
                ->assertCreated()
                ->assertJsonPath('data.talent_status', 'talent:2');
        }

        // Only an active Status Talent option is accepted.
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Carousel', 'talent_status' => 'creative:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);
    }

    public function test_list_detail_and_workflow_return_the_same_values_for_shared_fields(): void
    {
        $this->actingAs($this->user);
        $id = $this->postJson(self::ENDPOINT, [
            'title' => 'Konsistensi Antar Endpoint',
            'app' => 'app:1',
            'type' => 'Carousel',
            'production_start_date' => '2026-12-20',
            'upload_date' => '2026-12-28',
            ...$this->picPayload(),
        ])->assertCreated()->json('data.id');

        $this->patchJson(self::ENDPOINT."/{$id}/talent-status", ['talent_status' => 'talent:2'])->assertOk();
        $this->patchJson(self::ENDPOINT."/{$id}/production-status", ['production_status' => 'creative:2'])->assertOk();

        $month = $this->getJson(self::ENDPOINT.'?date_from=2000-01-01&date_to=2100-01-01&per_page=100')->assertOk();
        $row = collect($month->json('data'))->firstWhere('id', $id);
        $detail = $this->getJson(self::ENDPOINT."/{$id}")->assertOk()->json('data');
        $workflow = $this->getJson(self::ENDPOINT."/{$id}/workflow")->assertOk()->json('data');

        $this->assertNotNull($row);
        foreach ([
            'id', 'title', 'pic_account_id', 'pic_division_id', 'talent_status', 'talent_name', 'link',
            'upload_date', 'production_start_date', 'script_due_date', 'script_late', 'production_status',
        ] as $field) {
            $this->assertSame($detail[$field], $row[$field], "list vs detail: {$field}");
            $this->assertSame($detail[$field], $workflow[$field], "detail vs workflow: {$field}");
        }
    }

    public function test_store_requires_pic_like_pic_endpoint_and_records_assignment_and_first_deadline(): void
    {
        $payload = ['title' => 'Konten PIC', 'app' => 'app:1', 'type' => 'Video'];
        $inactive = Account::create([
            'role_id' => $this->user->role_id,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Akun Nonaktif',
            'username' => 'inactive.crt',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);
        $other = Division::create(['code_division' => 'OPS', 'name' => 'Operasional']);

        $this->actingAs($this->user);

        $this->postJson(self::ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_division_id', 'pic_account_id']);
        $this->postJson(self::ENDPOINT, [...$payload, 'pic_division_id' => $this->creativeDivision->id, 'pic_account_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pic_account_id']);
        $this->postJson(self::ENDPOINT, [...$payload, 'pic_division_id' => $this->marketingDivision->id, 'pic_account_id' => $this->picCreative->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pic_account_id']);
        $this->postJson(self::ENDPOINT, [...$payload, 'pic_division_id' => $other->id, 'pic_account_id' => $this->picCreative->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pic_division_id']);
        $this->postJson(self::ENDPOINT, [...$payload, ...$this->picPayload(), 'upload_date' => '20-12-2026'])
            ->assertUnprocessable()->assertJsonValidationErrors(['upload_date']);

        $this->assertSame(0, Content::count());
        $this->assertSame(0, ContentEvent::count());

        $response = $this->postJson(self::ENDPOINT, [...$payload, ...$this->picPayload(), 'upload_date' => '2026-12-20'])
            ->assertCreated()
            ->assertJsonPath('data.pic_account_id', $this->picCreative->id)
            ->assertJsonPath('data.pic_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.pic.fullname', 'Dimas Creative')
            ->assertJsonPath('data.upload_date', '2026-12-20')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', null)
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->picCreative->id)
            ->assertJsonPath('data.assignment_history.0.user_id', $this->user->id)
            ->assertJsonCount(1, 'data.deadline_history')
            ->assertJsonPath('data.deadline_history.0.from_value', null)
            ->assertJsonPath('data.deadline_history.0.to_value', '2026-12-20')
            ->assertJsonPath('data.deadline_history.0.reason', null);

        // Without upload_date the content has no deadline event.
        $this->postJson(self::ENDPOINT, [...$payload, ...$this->picPayload()])
            ->assertCreated()
            ->assertJsonPath('data.upload_date', null)
            ->assertJsonCount(0, 'data.deadline_history');
        $this->assertSame(1, ContentEvent::where('content_id', $response->json('data.id'))->where('field', 'upload_date')->count());
    }

    public function test_store_auto_numbers_type_no_per_type_and_rejects_taken_numbers(): void
    {
        Content::factory()->create(['type' => 'Video', 'type_no' => 13]);
        $this->actingAs($this->user);
        $base = ['title' => 'Nomor Otomatis', 'app' => 'app:1', ...$this->picPayload()];

        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video'])->assertCreated()->assertJsonPath('data.type_no', 14);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video'])->assertCreated()->assertJsonPath('data.type_no', 15);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Carousel'])->assertCreated()->assertJsonPath('data.type_no', 1);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video', 'type_no' => 40])->assertCreated()->assertJsonPath('data.type_no', 40);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video'])->assertCreated()->assertJsonPath('data.type_no', 41);
        $this->postJson(self::ENDPOINT, [...$base, 'type' => 'Video', 'type_no' => 40])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_no']);

        $numbers = Content::where('type', 'Video')->pluck('type_no');
        $this->assertSame($numbers->count(), $numbers->unique()->count());
    }

    public function test_store_retries_a_colliding_auto_number_and_never_returns_a_server_error(): void
    {
        $this->actingAs($this->user);
        $payload = ['title' => 'Balapan', 'app' => 'app:1', 'type' => 'Video', ...$this->picPayload()];
        $collisions = 0;
        $busy = false;

        // Simulates a concurrent Create taking the same (type, type_no) between the MAX() read and the insert.
        Content::creating(function (Content $content) use (&$collisions, &$busy) {
            if ($collisions > 0 && ! $busy) {
                $busy = true;
                $collisions--;
                Content::factory()->create(['type' => $content->type, 'type_no' => $content->type_no]);
                $busy = false;
            }
        });

        $collisions = 1;
        $this->postJson(self::ENDPOINT, $payload)->assertCreated()->assertJsonPath('data.type_no', 1);

        // Every attempt collides: the auto-number is given up with a validation error, not a 500.
        $collisions = 10;
        $this->postJson(self::ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_no']);

        // A client-chosen number is never retried.
        $collisions = 1;
        $this->postJson(self::ENDPOINT, [...$payload, 'type_no' => 90])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_no']);
    }

    public function test_index_searches_titles_and_lists_contents_without_a_deadline_in_the_backend(): void
    {
        // Today is 2026-12-07 (frozen in setUp).
        $make = fn (string $title, ?string $uploadDate, string $status, string $created = '2026-12-01', array $extra = []) => Content::factory()->create([
            'title' => $title,
            'upload_date' => $uploadDate,
            'production_status' => $status,
            'created_date' => $created,
            ...$extra,
        ]);
        $make('Promo Natal', '2026-12-20', 'creative:2');
        $make('PROMO akhir tahun', null, 'creative:3');
        $make('Diskon 50% hari ini', null, 'creative:1');
        $make('Diskon 50x', null, 'creative:1', '2026-11-20');
        $make('Tayang tanpa deadline', null, 'creative:7');
        $make('Arsip tanpa deadline', null, 'creative:3', '2026-12-01', ['archived' => true]);
        $make('Konten biasa', '2026-12-10', 'creative:1');

        $this->actingAs($this->user);
        $call = fn (string $query) => $this->getJson(self::ENDPOINT.'?date_from=2026-12-01&date_to=2026-12-31&'.$query)->assertOk();
        $titles = fn (string $query) => collect($call($query)->json('data'))->pluck('title')->sort()->values()->all();

        // Title search is case-insensitive, trimmed, and combines with the other filters and the total.
        $this->assertSame(['PROMO akhir tahun', 'Promo Natal'], $titles('search=promo'));
        $this->assertSame(['PROMO akhir tahun', 'Promo Natal'], $titles('search=+PROMO+'));
        $this->assertSame(['Promo Natal'], $titles('search=promo&statuses[]=creative:2'));
        $this->assertSame(2, $call('search=promo')->json('meta.total'));
        $this->assertSame('promo', $call('search=promo')->json('meta.search'));
        $this->assertSame([], $titles('search=tidak-ada'));

        // % and _ are searched literally, not as wildcards.
        $this->assertSame(['Diskon 50% hari ini'], $titles('search=50%25'));
        $this->assertCount(5, $titles('search='), 'a blank search does not filter');

        // deadline=none: not archived, not Posted, no upload_date, period on created_date.
        $this->assertSame(['Diskon 50% hari ini', 'PROMO akhir tahun'], $titles('deadline=none'));
        $this->assertSame('created_date', $call('deadline=none')->json('meta.date_basis'));
        $this->assertSame('none', $call('deadline=none')->json('meta.deadline'));
        $this->assertSame(['PROMO akhir tahun'], $titles('deadline=none&search=promo'));
        $this->assertSame(['Diskon 50x'], collect($this->getJson(self::ENDPOINT.'?month=2026-11&deadline=none')->assertOk()->json('data'))->pluck('title')->all());

        // The search is limited in length and cannot be sent as a list.
        $this->getJson(self::ENDPOINT.'?search='.str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors(['search']);
        $this->getJson(self::ENDPOINT.'?search[]=a')->assertUnprocessable()->assertJsonValidationErrors(['search']);
        $this->getJson(self::ENDPOINT.'?deadline=none&queue_group=qc')->assertUnprocessable()->assertJsonValidationErrors(['queue_group']);
    }

    public function test_index_pic_metric_drilldown_matches_the_contribution_endpoint_rows(): void
    {
        $this->actingAs($this->user);
        $creative = $this->creativeDivision->id;
        $marketing = $this->marketingDivision->id;
        $pic = $this->picCreative->id;

        $make = function (array $attrs, array $events = []) {
            $content = Content::factory()->create([
                'app' => 'app:1',
                'type' => 'Video',
                'created_date' => '2026-12-01',
                'production_status' => 'creative:1',
                'archived' => false,
                ...$attrs,
            ]);
            foreach ($events as [$to, $at]) {
                ContentEvent::factory()->create([
                    'content_id' => $content->id, 'user_id' => $this->user->id,
                    'field' => 'pic_account_id', 'from_value' => null, 'to_value' => (string) $to, 'at' => $at,
                ]);
            }

            return $content;
        };

        $a = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative], [[$pic, '2026-12-03 09:00:00']]);
        // Reassigned away: still counts for the first PIC, and is not filtered by the current PIC.
        $b = $make(['pic_account_id' => $this->picMarketing->id, 'pic_division_id' => $creative], [[$pic, '2026-12-04 09:00:00'], [$this->picMarketing->id, '2026-12-06 09:00:00']]);
        $archived = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative, 'archived' => true], [[$pic, '2026-12-05 09:00:00']]);
        // Same PIC on another content division is a separate row.
        $other = $make(['pic_account_id' => $pic, 'pic_division_id' => $marketing], [[$pic, '2026-12-02 09:00:00']]);
        $outside = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative], [[$pic, '2026-11-20 09:00:00']]);
        $posted = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative, 'production_status' => 'creative:7', 'upload_date' => '2026-12-10']);
        $postedArchived = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative, 'production_status' => 'creative:7', 'upload_date' => '2026-12-11', 'archived' => true]);
        $notPosted = $make(['pic_account_id' => $pic, 'pic_division_id' => $creative, 'upload_date' => '2026-12-12']);

        $contribution = $this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')->assertOk()->json('data.items');
        $row = collect($contribution)->first(fn ($i) => $i['account_id'] === $pic && $i['division']['id'] === $creative);

        $ids = fn (string $query) => collect($this->getJson(self::ENDPOINT.'?month=2026-12&'.$query)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $assigned = $ids("pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=assigned");
        $this->assertSame($row['assigned_count'], count($assigned));
        $this->assertSame([$a->id, $b->id, $archived->id], $assigned);

        $completed = $ids("pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=completed");
        $this->assertSame($row['completed_count'], count($completed));
        $this->assertSame([$posted->id, $postedArchived->id], $completed);

        // The second division is its own row.
        $this->assertSame([$other->id], $ids("pic_ids[]={$pic}&division_ids[]={$marketing}&pic_metric=assigned"));

        // Title search narrows both metrics before pagination, and meta.total follows it (Adib review #220).
        $archived->update(['title' => 'Promo Natal']);
        $posted->update(['title' => 'Promo Tahun Baru']);
        $a->update(['title' => 'Diskon Akhir']);
        $this->assertSame([$archived->id], $ids("pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=assigned&search=promo+natal"));
        $this->assertSame([$posted->id], $ids("pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=completed&search=promo"));
        $this->getJson(self::ENDPOINT."?month=2026-12&pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=assigned&search=promo&per_page=1")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(1, 'data');
        $this->getJson(self::ENDPOINT."?month=2026-12&pic_ids[]={$pic}&division_ids[]={$creative}&pic_metric=assigned")
            ->assertOk()->assertJsonPath('meta.total', $row['assigned_count']);

        // Plain Worksheet listing stays active-only.
        $this->assertNotContains($archived->id, $ids("pic_ids[]={$pic}"));

        $this->getJson(self::ENDPOINT.'?month=2026-12&pic_metric=assigned&deadline=overdue')
            ->assertUnprocessable()->assertJsonValidationErrors(['pic_metric']);
        $this->getJson(self::ENDPOINT.'?month=2026-12&pic_metric=nope')
            ->assertUnprocessable()->assertJsonValidationErrors(['pic_metric']);
        $this->getJson(self::ENDPOINT.'?month=2026-12&pic_metric=assigned')
            ->assertOk()->assertJsonPath('meta.pic_metric', 'assigned')->assertJsonPath('meta.date_basis', 'assignment_date');

        $this->assertNotContains($outside->id, $assigned);
        $this->assertNotContains($notPosted->id, $completed);
    }

    public function test_index_accepts_dashboard_deadline_and_queue_group_links_that_match_dashboard_counts(): void
    {
        // Today is 2026-12-07 (frozen in setUp).
        $make = fn (string $title, ?string $uploadDate, string $status, array $extra = []) => Content::factory()->create([
            'title' => $title,
            'upload_date' => $uploadDate,
            'production_status' => $status,
            'created_date' => '2026-12-01',
            ...$extra,
        ]);
        $make('Telat lama', '2026-11-20', 'creative:3');
        $make('Telat kemarin', '2026-12-06', 'creative:4');
        $make('Tayang telat', '2026-12-02', 'creative:7');
        $make('Arsip telat', '2026-12-03', 'creative:3', ['archived' => true]);
        $make('Hari ini', '2026-12-07', 'creative:2');
        $make('Hari ini tayang', '2026-12-07', 'creative:7');
        $make('Besok', '2026-12-08', 'creative:1');
        $make('Lusa revisi', '2026-12-09', 'creative:5');
        $make('Jauh', '2026-12-30', 'creative:1');
        $make('Tanpa deadline', null, 'creative:3');
        $make('Siap upload', '2026-12-15', 'creative:6');

        $this->actingAs($this->user);
        $titles = fn (string $query) => collect($this->getJson(self::ENDPOINT.'?'.$query)->assertOk()->json('data'))->pluck('title')->sort()->values()->all();

        // Overdue is open-ended backwards: date_to alone is valid and Posted/archived/today are excluded.
        $this->assertSame(['Telat kemarin', 'Telat lama'], $titles('deadline=overdue&date_to=2026-12-06'));
        $this->assertSame(['Telat kemarin', 'Telat lama'], $titles('deadline=overdue&date_from=2026-11-01&date_to=2026-12-31'));
        $this->assertSame(['Telat kemarin'], $titles('deadline=overdue&date_from=2026-12-01&date_to=2026-12-06'));
        $this->assertSame(['Hari ini'], $titles('deadline=due_today&date_from=2026-12-07&date_to=2026-12-07'));
        $this->assertSame(['Besok', 'Lusa revisi'], $titles('deadline=upcoming&date_from=2026-12-08&date_to=2026-12-10'));
        $this->assertSame(['Besok', 'Lusa revisi'], $titles('deadline=upcoming'));

        // queue_group follows the Production Queue grouping (upload_date period, created_date fallback, Posted excluded).
        $this->assertSame(['Besok', 'Jauh'], $titles('queue_group=script&date_from=2026-12-01&date_to=2026-12-31'));
        $this->assertSame(['Hari ini', 'Tanpa deadline'], $titles('queue_group=editing&date_from=2026-12-01&date_to=2026-12-31'));
        $this->assertSame(['Telat kemarin'], $titles('queue_group=qc&date_from=2026-12-01&date_to=2026-12-31'));
        $this->assertSame(['Lusa revisi'], $titles('queue_group=revision&date_from=2026-12-01&date_to=2026-12-31'));
        $this->assertSame(['Siap upload'], $titles('queue_group=upload&date_from=2026-12-01&date_to=2026-12-31'));

        // Without deadline or queue_group the period stays created_date.
        $this->assertCount(10, $titles('date_from=2026-12-01&date_to=2026-12-01'));
        $this->assertSame([], $titles('date_from=2026-12-02&date_to=2026-12-31'));

        $this->getJson(self::ENDPOINT.'?deadline=overdue&queue_group=qc')->assertUnprocessable()->assertJsonValidationErrors(['queue_group']);
        $this->getJson(self::ENDPOINT.'?deadline=soon')->assertUnprocessable()->assertJsonValidationErrors(['deadline']);
        $this->getJson(self::ENDPOINT.'?queue_group=ready')->assertUnprocessable()->assertJsonValidationErrors(['queue_group']);
        $this->getJson(self::ENDPOINT.'?deadline=due_today&date_to=2026-12-07')->assertUnprocessable()->assertJsonValidationErrors(['date_from']);

        // Counts match the Dashboard indicators for the same filter.
        $dashboard = $this->getJson('/api/creative-desk/dashboard/deadlines?date_from=2026-12-01&date_to=2026-12-31')->assertOk()->json('data.categories');
        foreach ($dashboard as $category) {
            $query = 'deadline='.$category['key'].'&date_to='.$category['deadline_to'];
            if ($category['deadline_from'] !== null) {
                $query .= '&date_from='.$category['deadline_from'];
            }
            $this->assertCount($category['count'], $titles($query), "deadline {$category['key']}");
        }

        $queue = $this->getJson('/api/creative-desk/dashboard/production-queue?date_from=2026-12-01&date_to=2026-12-31')->assertOk()->json('data.groups');
        foreach ($queue as $group) {
            $this->assertCount($group['count'], $titles('queue_group='.$group['key'].'&date_from=2026-12-01&date_to=2026-12-31'), "queue {$group['key']}");
        }
    }
}
