<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Carbon\CarbonInterface;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateKontenModelAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private Account $marketingAccount;

    private Account $picAccount;

    private Account $publisherAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $staffRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->marketingAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.edt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->publisherAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketingDivision->id,
            'fullname' => 'Rina Publisher',
            'username' => 'rina.pub',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_option_model_uses_string_primary_key_and_key_archived_scopes(): void
    {
        $archivedApp = Option::factory()->archived()->create([
            'id' => 'app:99',
            'key' => 'app',
            'label' => 'Archived App',
            'sort' => 50,
        ]);

        $found = Option::find('app:99');

        $this->assertNotNull($found);
        $this->assertSame('app:99', $found->id);
        $this->assertFalse($found->getIncrementing());
        $this->assertSame('string', $found->getKeyType());
        $this->assertTrue($found->archived);
        $this->assertSame(50, $found->sort);

        $activeApps = Option::forKey('app')->active()->get();
        $archivedApps = Option::forKey('app')->archived()->get();

        $this->assertCount(10, $activeApps);
        $this->assertSame('app:1', $activeApps->first()->id);
        $this->assertSame([$archivedApp->id], $archivedApps->pluck('id')->all());
    }

    public function test_content_resolves_all_option_account_and_event_relations_and_casts(): void
    {
        $content = Content::factory()->create([
            'title' => 'Video Tips UTBK',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 1,
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-05',
            'production_start_date' => '2026-12-04',
            'talent_status' => 'talent:2',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:2',
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->picAccount->id,
            'pic_division_id' => $this->picAccount->division_id,
            'published_by' => $this->publisherAccount->id,
            'script_ready_at' => '2026-12-01 09:00:00',
            'talent_done_at' => '2026-12-02 10:30:00',
            'production_done_at' => '2026-12-03 14:15:00',
            'link_at' => '2026-12-03 14:20:00',
            'published_date' => '2026-12-05',
            'archived' => false,
            'revision' => 2,
        ]);

        $olderEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->marketingAccount->id,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => '2026-12-04',
            'reason' => null,
            'at' => '2026-12-01 08:00:00',
        ]);

        $newerEvent = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->picAccount->id,
            'field' => 'upload_date',
            'from_value' => '2026-12-04',
            'to_value' => '2026-12-05',
            'reason' => 'Revisi audio selesai besok',
            'at' => '2026-12-02 11:00:00',
        ]);

        $loaded = Content::with([
            'appOption',
            'talentStatusOption',
            'talentNameOption',
            'productionStatusOption',
            'marketingUser',
            'pic',
            'picDivision',
            'publisher',
            'events.actor',
        ])->findOrFail($content->id);

        $this->assertSame('JadiASN', $loaded->appOption->label);
        $this->assertSame('Dijadwalkan', $loaded->talentStatusOption->label);
        $this->assertSame('Talent 1', $loaded->talentNameOption->label);
        $this->assertSame('Execution', $loaded->productionStatusOption->label);

        $this->assertSame($this->marketingAccount->id, $loaded->marketingUser->id);
        $this->assertSame($this->picAccount->id, $loaded->pic->id);
        $this->assertSame($this->picAccount->division_id, $loaded->picDivision->id);
        $this->assertSame($this->publisherAccount->id, $loaded->publisher->id);

        $this->assertSame([$newerEvent->id, $olderEvent->id], $loaded->events->pluck('id')->all());
        $this->assertSame($this->picAccount->id, $loaded->events->first()->actor->id);
        $this->assertSame('Revisi audio selesai besok', $loaded->events->first()->reason);

        $this->assertInstanceOf(CarbonInterface::class, $loaded->created_date);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->upload_date);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->production_start_date);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->published_date);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->script_ready_at);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->talent_done_at);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->production_done_at);
        $this->assertInstanceOf(CarbonInterface::class, $loaded->link_at);
        $this->assertFalse($loaded->archived);
        $this->assertSame(2, $loaded->revision);

        // Raw FK strings remain intact alongside serialized relations.
        $serialized = $loaded->toArray();
        $this->assertSame('2026-12-04', $serialized['production_start_date']);
        $this->assertSame('app:1', $serialized['app']);
        $this->assertSame('JadiASN', $serialized['app_option']['label']);
    }

    public function test_content_and_event_handle_nullable_relations_and_empty_history(): void
    {
        $content = Content::factory()->create([
            'upload_date' => null,
            'production_start_date' => null,
            'talent_status' => null,
            'talent_name' => null,
            'marketing_user_id' => null,
            'published_by' => null,
            'published_date' => null,
        ]);

        $loaded = Content::forWorksheet()->with('events')->findOrFail($content->id);

        $this->assertNull($loaded->upload_date);
        $this->assertNull($loaded->production_start_date);
        $this->assertNull($loaded->talentStatusOption);
        $this->assertNull($loaded->talentNameOption);
        $this->assertNull($loaded->marketingUser);
        $this->assertNull($loaded->publisher);
        $this->assertCount(0, $loaded->events);

        $eventWithoutActor = ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => null,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:2',
            'reason' => null,
            'at' => '2026-12-01 12:00:00',
        ]);

        $loadedEvent = ContentEvent::with(['content', 'actor'])->findOrFail($eventWithoutActor->id);

        $this->assertFalse($loadedEvent->usesTimestamps());
        $this->assertSame($content->id, $loadedEvent->content->id);
        $this->assertNull($loadedEvent->actor);
        $this->assertNull($loadedEvent->reason);
        $this->assertInstanceOf(CarbonInterface::class, $loadedEvent->at);
    }

    /**
     * @param  array<string, mixed>  $invalidAttributes
     */
    #[DataProvider('invalidContentForeignKeysProvider')]
    public function test_content_rejects_invalid_foreign_key_references(array $invalidAttributes): void
    {
        $this->expectException(QueryException::class);

        Content::factory()->create($invalidAttributes);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidContentForeignKeysProvider(): array
    {
        return [
            'nonexistent app option' => [['app' => 'app:does-not-exist']],
            'nonexistent talent_status option' => [['talent_status' => 'talent:999']],
            'nonexistent talent_name option' => [['talent_name' => 'talentName:999']],
            'nonexistent production_status option' => [['production_status' => 'creative:999']],
            'nonexistent marketing_user_id account' => [['marketing_user_id' => 999999]],
            'nonexistent pic_account_id account' => [['pic_account_id' => 999999]],
            'nonexistent published_by account' => [['published_by' => 999999]],
        ];
    }

    public function test_content_event_rejects_nonexistent_content_and_actor(): void
    {
        try {
            ContentEvent::factory()->create(['content_id' => 999999]);
            $this->fail('Expected QueryException for nonexistent content_id.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $content = Content::factory()->create();

        $this->expectException(QueryException::class);
        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => 999999,
        ]);
    }

    public function test_worksheet_scope_excludes_archived_and_eager_loading_never_duplicates_contents(): void
    {
        $first = Content::factory()->create([
            'title' => 'Active Video 1',
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->picAccount->id,
        ]);

        $second = Content::factory()->create([
            'title' => 'Active Carousel 2',
            'type' => 'Carousel',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:2',
            'published_by' => $this->publisherAccount->id,
        ]);

        $archived = Content::factory()->archived()->create([
            'title' => 'Archived Singlepost',
            'type' => 'Singlepost',
        ]);

        // Multiple events per content would duplicate rows if queried via raw joins.
        ContentEvent::factory()->count(4)->create([
            'content_id' => $first->id,
            'user_id' => $this->marketingAccount->id,
        ]);

        ContentEvent::factory()->count(3)->create([
            'content_id' => $second->id,
            'user_id' => $this->picAccount->id,
        ]);

        $worksheetRows = Content::forWorksheet()->with('events')->orderBy('id')->get();

        $this->assertCount(2, $worksheetRows);
        $this->assertSame([$first->id, $second->id], $worksheetRows->pluck('id')->all());
        $this->assertNotContains($archived->id, $worksheetRows->pluck('id')->all());

        $this->assertTrue($worksheetRows->first()->relationLoaded('appOption'));
        $this->assertTrue($worksheetRows->first()->relationLoaded('pic'));
        $this->assertTrue($worksheetRows->first()->relationLoaded('events'));
        $this->assertCount(4, $worksheetRows->first()->events);
        $this->assertCount(3, $worksheetRows->last()->events);

        $archivedRows = Content::archived()->get();
        $this->assertSame([$archived->id], $archivedRows->pluck('id')->all());
    }

    public function test_content_sheet_persists_valid_json_and_reads_back_with_same_structure_and_types(): void
    {
        $payload = [
            'hook' => 'Strategi belajar SNBT: fokus materi inti & latihan soal',
            'notes' => 'Catatan produksi: kutipan "resmi", simbol Rp 50.000, aksen café',
            'duration_seconds' => 45,
            'is_sponsored' => false,
            'has_voiceover' => true,
            'slides' => [
                ['no' => 1, 'headline' => 'Pembuka', 'approved' => true],
                ['no' => 2, 'headline' => 'Poin utama', 'approved' => false],
            ],
        ];

        $content = Content::factory()->create(['sheet' => $payload]);

        $rawSheet = DB::table('contents')->where('id', $content->id)->value('sheet');

        $this->assertIsString($rawSheet);
        $this->assertTrue(json_validate($rawSheet));

        $found = Content::findOrFail($content->id);
        $fresh = $content->fresh();

        $this->assertSame($payload, $found->sheet);
        $this->assertSame($payload, $fresh->sheet);
    }

    public function test_content_sheet_handles_null_and_empty_array(): void
    {
        $nullContent = Content::factory()->create(['sheet' => null]);

        $this->assertNull(DB::table('contents')->where('id', $nullContent->id)->value('sheet'));
        $this->assertNull(Content::findOrFail($nullContent->id)->sheet);

        $emptyContent = Content::factory()->create(['sheet' => []]);
        $rawEmpty = DB::table('contents')->where('id', $emptyContent->id)->value('sheet');

        $this->assertSame('[]', $rawEmpty);
        $this->assertTrue(json_validate($rawEmpty));
        $this->assertSame([], Content::findOrFail($emptyContent->id)->sheet);

        $nullContent->update(['sheet' => ['draft' => true]]);
        $this->assertSame(['draft' => true], $nullContent->fresh()->sheet);

        $nullContent->update(['sheet' => null]);
        $this->assertNull(DB::table('contents')->where('id', $nullContent->id)->value('sheet'));
        $this->assertNull($nullContent->fresh()->sheet);
    }

    public function test_content_sheet_keeps_consistency_across_updates_and_worksheet_scope(): void
    {
        $initial = [
            'script' => ['opening' => 'Halo pejuang ASN', 'cta' => 'Cek link bio'],
            'shots' => 4,
            'ready' => false,
        ];

        $content = Content::factory()->create(['sheet' => $initial]);

        $loaded = Content::findOrFail($content->id);
        $updated = $loaded->sheet;
        $updated['ready'] = true;
        $loaded->update(['sheet' => $updated]);

        $expected = [
            'script' => ['opening' => 'Halo pejuang ASN', 'cta' => 'Cek link bio'],
            'shots' => 4,
            'ready' => true,
        ];

        $this->assertSame($expected, $content->fresh()->sheet);

        $worksheetRow = Content::forWorksheet()->findOrFail($content->id);
        $this->assertIsArray($worksheetRow->sheet);
        $this->assertSame($expected, $worksheetRow->sheet);
    }

    public function test_content_sheet_returns_null_when_raw_database_value_is_invalid_json(): void
    {
        $content = Content::factory()->create(['sheet' => null]);

        DB::table('contents')
            ->where('id', $content->id)
            ->update(['sheet' => 'not-valid-json']);

        $loaded = Content::findOrFail($content->id);

        // Laravel's built-in array cast decodes via json_decode(..., true), yielding null for malformed JSON.
        $this->assertNull($loaded->sheet);
    }

    public function test_content_date_columns_serialize_as_ymd_without_timezone_shift(): void
    {
        $content = Content::factory()->create([
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-05',
            'published_date' => '2026-12-05',
        ]);

        $fresh = $content->fresh();
        $array = $fresh->toArray();

        $this->assertSame('2026-12-05', $array['upload_date']);
        $this->assertSame('2026-12-05', $array['created_date']);
        $this->assertSame('2026-12-05', $array['published_date']);

        $decoded = json_decode($fresh->toJson(), true);

        $this->assertSame('2026-12-05', $decoded['upload_date']);
        $this->assertSame('2026-12-05', $decoded['created_date']);
        $this->assertSame('2026-12-05', $decoded['published_date']);

        $this->assertInstanceOf(CarbonInterface::class, $fresh->upload_date);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->created_date);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->published_date);
        $this->assertSame('2026-12-05', $fresh->upload_date->toDateString());
        $this->assertSame('2026-12-05', $fresh->created_date->toDateString());
        $this->assertSame('2026-12-05', $fresh->published_date->toDateString());

        $withoutDeadline = Content::factory()->create([
            'upload_date' => null,
            'published_date' => null,
        ]);

        $nullArray = $withoutDeadline->fresh()->toArray();
        $this->assertNull($nullArray['upload_date']);
        $this->assertNull($nullArray['published_date']);
    }
}
