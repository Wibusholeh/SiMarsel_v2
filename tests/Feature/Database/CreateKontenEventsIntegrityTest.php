<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CreateKontenEventsIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Account $actor;

    private int $contentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $staffRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $this->actor = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->contentId = DB::table('contents')->insertGetId([
            'title' => 'Video Edukasi',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => null,
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->actor->id,
            'pic_account_id' => $this->actor->id,
            'pic_division_id' => $this->actor->division_id,
            'archived' => false,
            'revision' => 1,
        ]);
    }

    public function test_events_reason_is_nullable_for_first_deadline_and_non_deadline_events_and_stores_deadline_change_reason(): void
    {
        $this->assertTrue(Schema::hasColumn('events', 'reason'));

        DB::table('events')->insert([
            [
                'content_id' => $this->contentId,
                'user_id' => $this->actor->id,
                'field' => 'created',
                'from_value' => null,
                'to_value' => 'Dibuat',
                'reason' => null,
                'at' => '2026-11-25 09:00:00',
            ],
            [
                'content_id' => $this->contentId,
                'user_id' => $this->actor->id,
                'field' => 'upload_date',
                'from_value' => null,
                'to_value' => '2026-12-01',
                'reason' => null,
                'at' => '2026-11-25 09:05:00',
            ],
            [
                'content_id' => $this->contentId,
                'user_id' => $this->actor->id,
                'field' => 'upload_date',
                'from_value' => '2026-12-01',
                'to_value' => '2026-12-05',
                'reason' => 'Talent berhalangan jadwal shooting',
                'at' => '2026-11-25 10:00:00',
            ],
        ]);

        $events = DB::table('events')->where('content_id', $this->contentId)->orderBy('id')->get();

        $this->assertCount(3, $events);
        $this->assertNull($events[0]->reason);
        $this->assertNull($events[1]->from_value);
        $this->assertSame('2026-12-01', $events[1]->to_value);
        $this->assertNull($events[1]->reason);
        $this->assertSame('2026-12-01', $events[2]->from_value);
        $this->assertSame('2026-12-05', $events[2]->to_value);
        $this->assertSame('Talent berhalangan jadwal shooting', $events[2]->reason);
    }

    public function test_archiving_content_preserves_all_history_events(): void
    {
        DB::table('events')->insert([
            'content_id' => $this->contentId,
            'user_id' => $this->actor->id,
            'field' => 'upload_date',
            'from_value' => '2026-12-01',
            'to_value' => '2026-12-03',
            'reason' => 'Penyesuaian jadwal kampanye',
            'at' => '2026-11-25 11:00:00',
        ]);

        DB::table('contents')->where('id', $this->contentId)->update(['archived' => true]);

        $this->assertSame(1, DB::table('events')->where('content_id', $this->contentId)->count());
        $this->assertTrue((bool) DB::table('contents')->where('id', $this->contentId)->value('archived'));
    }

    public function test_physical_delete_of_content_or_actor_is_restricted_when_history_events_exist(): void
    {
        DB::table('events')->insert([
            'content_id' => $this->contentId,
            'user_id' => $this->actor->id,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => '2026-12-01',
            'reason' => null,
            'at' => '2026-11-25 11:30:00',
        ]);

        try {
            DB::table('contents')->where('id', $this->contentId)->delete();
            $this->fail('Deleting content with history events must be blocked by ON DELETE RESTRICT');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('events')->where('content_id', $this->contentId)->count());
        }

        // Remove marketing_user_id from contents so only events.user_id references $this->actor.
        DB::table('contents')->where('id', $this->contentId)->update(['marketing_user_id' => null]);

        try {
            DB::table('accounts')->where('id', $this->actor->id)->delete();
            $this->fail('Deleting account referenced by events.user_id must be blocked by ON DELETE RESTRICT');
        } catch (QueryException) {
            $this->assertDatabaseHas('accounts', ['id' => $this->actor->id]);
        }

        // Deactivating the actor keeps full historical attribution intact.
        $this->actor->update(['is_active' => false]);
        $this->assertDatabaseHas('events', [
            'content_id' => $this->contentId,
            'user_id' => $this->actor->id,
        ]);
    }
}
