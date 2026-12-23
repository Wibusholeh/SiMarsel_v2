<?php

namespace Tests\Feature\Account;

use App\Exceptions\LastActiveAdminException;
use App\Models\Account;
use App\Models\Division;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AccountService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $manager;

    private Account $employee;

    private int $adminRoleId;

    private int $managerRoleId;

    private int $employeeRoleId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->adminRoleId = Role::where('code_role', Role::ADMIN)->value('id');
        $this->managerRoleId = Role::where('code_role', Role::MANAGER)->value('id');
        $this->employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->admin = Account::where('username', 'admin')->firstOrFail();
        $this->manager = Account::create([
            'role_id' => $this->managerRoleId,
            'fullname' => 'Manager Uji',
            'username' => 'manager.uji',
            'password' => 'Manager123!',
        ]);
        $this->employee = Account::create([
            'role_id' => $this->employeeRoleId,
            'fullname' => 'Staff Uji',
            'username' => 'staff.uji',
            'password' => 'Staff123!',
        ]);
    }

    public function test_manager_cannot_create_update_change_password_promote_or_delete_admin(): void
    {
        $this->actingAs($this->manager);
        $forbidden = ['message' => 'Anda tidak memiliki akses untuk melakukan aksi ini.'];

        // Create Admin
        $this->postJson('/api/accounts', [
            'fullname' => 'Admin Ilegal',
            'username' => 'admin.ilegal',
            'password' => 'Secret123!',
            'role_id' => $this->adminRoleId,
            'division_id' => null,
        ])->assertForbidden()->assertExactJson($forbidden);

        // Promote non-Admin to Admin
        $this->patchJson("/api/accounts/{$this->employee->id}", [
            'role_id' => $this->adminRoleId,
        ])->assertForbidden()->assertExactJson($forbidden);

        // Update Admin profile
        $this->putJson("/api/accounts/{$this->admin->id}", [
            'fullname' => 'Dibajak',
        ])->assertForbidden()->assertExactJson($forbidden);

        // Change Admin password
        $this->patchJson("/api/accounts/{$this->admin->id}", [
            'password' => 'Hijacked123!',
        ])->assertForbidden()->assertExactJson($forbidden);

        // Demote Admin
        $this->patchJson("/api/accounts/{$this->admin->id}", [
            'role_id' => $this->employeeRoleId,
        ])->assertForbidden()->assertExactJson($forbidden);

        // Delete Admin
        $this->deleteJson("/api/accounts/{$this->admin->id}")
            ->assertForbidden()
            ->assertExactJson($forbidden);

        $this->admin->refresh();
        $this->assertTrue($this->admin->isAdmin());
        $this->assertSame('Admin', $this->admin->fullname);
        $this->assertFalse(Hash::check('Hijacked123!', $this->admin->password));
        $this->assertFalse($this->employee->fresh()->isAdmin());
        $this->assertDatabaseMissing('accounts', ['username' => 'admin.ilegal']);
    }

    public function test_admin_can_manage_all_accounts_including_other_admins(): void
    {
        $this->actingAs($this->admin);

        // Create second Admin
        $created = $this->postJson('/api/accounts', [
            'fullname' => 'Admin Kedua',
            'username' => 'admin.kedua',
            'password' => 'AdminDua123!',
            'role_id' => $this->adminRoleId,
            'division_id' => null,
        ])->assertCreated();

        $secondAdminId = $created->json('data.id');

        // Update second Admin password and fullname
        $this->patchJson("/api/accounts/{$secondAdminId}", [
            'fullname' => 'Admin Kedua Revisi',
            'password' => 'AdminBaru123!',
        ])->assertOk()->assertJsonPath('data.fullname', 'Admin Kedua Revisi');

        $secondAdmin = Account::findOrFail($secondAdminId);
        $this->assertTrue(Hash::check('AdminBaru123!', $secondAdmin->password));

        // Promote employee to Admin
        $this->patchJson("/api/accounts/{$this->employee->id}", [
            'role_id' => $this->adminRoleId,
        ])->assertOk()->assertJsonPath('data.role.code_role', Role::ADMIN);

        // Demote second Admin to Manager (still have admin + employee as active Admins)
        $this->patchJson("/api/accounts/{$secondAdminId}", [
            'role_id' => $this->managerRoleId,
        ])->assertOk()->assertJsonPath('data.role.code_role', Role::MANAGER);

        // Delete employee (Admin) since $this->admin remains active
        $this->deleteJson("/api/accounts/{$this->employee->id}")->assertOk();
        $this->assertDatabaseMissing('accounts', ['id' => $this->employee->id]);
    }

    public function test_admin_can_manage_divisions(): void
    {
        $this->actingAs($this->admin);

        $created = $this->postJson('/api/divisions', [
            'code_division' => 'OPS',
            'name' => 'Operations',
        ])->assertCreated();

        $divisionId = $created->json('data.id');

        $this->patchJson("/api/divisions/{$divisionId}", [
            'name' => 'Ops Center',
        ])->assertOk()->assertJsonPath('data.name', 'Ops Center');

        $this->deleteJson("/api/divisions/{$divisionId}")->assertOk();
        $this->assertDatabaseMissing('divisions', ['id' => $divisionId]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonManagerRoleProvider(): array
    {
        return [
            'Supervisor' => [Role::SUPERVISOR],
            'Staff' => [Role::EMPLOYEE],
            'Freelance' => [Role::FREELANCE],
        ];
    }

    #[DataProvider('nonManagerRoleProvider')]
    public function test_non_manager_roles_cannot_manage_accounts_or_divisions(string $roleCode): void
    {
        $actor = Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'fullname' => "Actor {$roleCode}",
            'username' => 'actor.'.strtolower($roleCode),
            'password' => 'Secret123!',
        ]);
        $division = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actingAs($actor);

        $this->postJson('/api/accounts', [
            'fullname' => 'Baru',
            'username' => 'baru.user',
            'password' => 'Secret123!',
            'role_id' => $this->employeeRoleId,
        ])->assertForbidden();
        $this->patchJson("/api/accounts/{$this->employee->id}", ['fullname' => 'X'])->assertForbidden();
        $this->deleteJson("/api/accounts/{$this->employee->id}")->assertForbidden();

        $this->postJson('/api/divisions', ['code_division' => 'NEW', 'name' => 'New Div'])->assertForbidden();
        $this->patchJson("/api/divisions/{$division->id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/divisions/{$division->id}")->assertForbidden();
    }

    public function test_last_active_admin_cannot_be_deleted_demoted_or_deactivated(): void
    {
        // An inactive Admin must NOT count as another active Admin.
        $inactiveAdmin = Account::create([
            'role_id' => $this->adminRoleId,
            'fullname' => 'Admin Nonaktif',
            'username' => 'admin.nonaktif',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $service = app(AccountService::class);

        // Cannot demote last active Admin
        try {
            $service->update($this->admin, ['role_id' => $this->managerRoleId], $this->manager);
            $this->fail('Expected LastActiveAdminException on demote.');
        } catch (LastActiveAdminException $e) {
            $this->assertSame('Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan.', $e->getMessage());
        }

        // Cannot deactivate last active Admin
        try {
            $service->update($this->admin, ['is_active' => false], $this->admin);
            $this->fail('Expected LastActiveAdminException on deactivate.');
        } catch (LastActiveAdminException $e) {
            $this->assertSame('Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan.', $e->getMessage());
        }

        // Cannot delete last active Admin
        try {
            $service->delete($this->admin, $this->manager);
            $this->fail('Expected LastActiveAdminException on delete.');
        } catch (LastActiveAdminException $e) {
            $this->assertSame('Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan.', $e->getMessage());
        }

        $this->admin->refresh();
        $this->assertTrue($this->admin->isAdmin());
        $this->assertTrue($this->admin->is_active);

        // Deleting an INACTIVE Admin while 1 active Admin exists is allowed
        $this->actingAs($this->admin)
            ->deleteJson("/api/accounts/{$inactiveAdmin->id}")
            ->assertOk();
        $this->assertDatabaseMissing('accounts', ['id' => $inactiveAdmin->id]);
    }

    public function test_second_active_admin_can_be_demoted_or_deactivated_leaving_one_protected_admin(): void
    {
        $secondAdmin = Account::create([
            'role_id' => $this->adminRoleId,
            'fullname' => 'Admin Kedua',
            'username' => 'admin.kedua',
            'password' => 'Secret123!',
        ]);

        // Deactivate second Admin succeeds while first Admin is active
        app(AccountService::class)->update($secondAdmin, ['is_active' => false], $this->admin);
        $this->assertFalse($secondAdmin->fresh()->is_active);

        // Now first Admin is the last active Admin and cannot be deactivated
        $this->expectException(LastActiveAdminException::class);
        app(AccountService::class)->update($this->admin, ['is_active' => false], $this->admin);
    }

    public function test_settings_pages_render_management_ui_for_admin_and_manager_with_admin_guards(): void
    {
        $this->actingAs($this->admin)->get('/settings?tab=accounts')
            ->assertOk()
            ->assertSee('id="create-fullname"', false)
            ->assertSee('x-show="canEdit(user)"', false)
            ->assertSee('x-show="canDelete(user)"', false)
            ->assertSee('role in assignableRoles', false);

        $this->actingAs($this->admin)->get('/settings?tab=divisions')
            ->assertOk()
            ->assertSee('id="create-division-code_division"', false);

        $this->actingAs($this->manager)->get('/settings?tab=accounts')
            ->assertOk()
            ->assertSee('id="create-fullname"', false)
            ->assertSee('x-show="canEdit(user)"', false)
            ->assertSee('role in assignableRoles', false);

        $this->actingAs($this->manager)->get('/settings?tab=divisions')
            ->assertOk()
            ->assertSee('id="create-division-code_division"', false);
    }

    public function test_promote_admin_migration_is_idempotent_creates_role_and_permissions_and_logs_audit(): void
    {
        $migration = require database_path('migrations/2026_12_17_000001_promote_admin_account_to_admin_role.php');

        // Simulate a legacy DB where admin is MGR and ADM role has not been seeded yet.
        DB::table('accounts')->where('username', 'admin')->update(['role_id' => $this->managerRoleId]);
        DB::table('role_permissions')->where('role_id', $this->adminRoleId)->delete();
        DB::table('roles')->where('code_role', Role::ADMIN)->delete();
        DB::table('account_role_changes')->delete();

        $migration->up();

        $newAdminRoleId = DB::table('roles')->where('code_role', Role::ADMIN)->value('id');
        $this->assertNotNull($newAdminRoleId);

        $admin = Account::where('username', 'admin')->with('role.permissions')->firstOrFail();
        $this->assertSame((int) $newAdminRoleId, (int) $admin->role_id);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasPermission(Permission::TASK_CREATE));
        $this->assertTrue($admin->hasPermission(Permission::TASK_DELETE));
        $this->assertSame(8, DB::table('role_permissions')->where('role_id', $newAdminRoleId)->count());

        $audits = DB::table('account_role_changes')->where('account_id', $admin->id)->get();
        $this->assertCount(1, $audits);
        $this->assertSame((int) $this->managerRoleId, (int) $audits[0]->old_role_id);
        $this->assertSame((int) $newAdminRoleId, (int) $audits[0]->new_role_id);
        $this->assertNull($audits[0]->changed_by);
        $this->assertSame('Sistem (migrasi)', $audits[0]->changed_by_fullname);
        $this->assertNull($audits[0]->changed_by_username);

        // Re-running migration is idempotent (no duplicate audit or role_permissions)
        $migration->up();
        $this->assertSame(1, DB::table('account_role_changes')->where('account_id', $admin->id)->count());
        $this->assertSame(8, DB::table('role_permissions')->where('role_id', $newAdminRoleId)->count());

        // Running without `admin` account does not fail
        DB::table('accounts')->where('username', 'admin')->delete();
        $migration->up();
        $this->assertDatabaseMissing('accounts', ['username' => 'admin']);
    }
}
