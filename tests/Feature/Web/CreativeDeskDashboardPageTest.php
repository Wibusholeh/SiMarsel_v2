<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreativeDeskDashboardPageTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/creative-desk/dashboard')->assertRedirect(route('login'));
    }

    public function test_manager_and_employee_can_open_the_dashboard_shell(): void
    {
        $employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);

        foreach ([$this->manager, $employee] as $account) {
            $this->actingAs($account)
                ->get(route('creative-desk.dashboard'))
                ->assertOk()
                ->assertSeeInOrder(['CreativeDesk / Dashboard', 'Dashboard'])
                ->assertSee('x-data="creativeDeskDashboard(', false)
                ->assertSeeInOrder(['role="radiogroup"', 'aria-label="Tipe konten"'], false)
                ->assertSee('aria-controls="filter-apps-list"', false)
                ->assertSee('aria-controls="filter-period-panel"', false)
                ->assertSeeInOrder(['data-panel="kpi"', 'data-panel="deadline"', 'data-panel="queue"', 'data-panel="target"', 'data-panel="contribution"'], false)
                ->assertSeeInOrder(['Ringkasan KPI', 'Perlu ditindak sekarang', 'Antrean produksi', 'Target &amp; capaian', 'Kontribusi PIC Produksi'], false)
                ->assertSee('x-data="creativeDeskTarget"', false)
                ->assertSee('x-data="creativeDeskDeadline"', false)
                ->assertSee(':data-deadline-category="category.key"', false)
                ->assertSee('x-data="creativeDeskQueue"', false)
                ->assertSee(':data-queue-group="group.key"', false)
                ->assertSeeInOrder(['id="target-tab-calendar"', 'id="target-tab-individual"'], false);
        }
    }

    public function test_sidebar_shows_creativedesk_section_with_dashboard_active_and_theme_toggle(): void
    {
        $response = $this->actingAs($this->manager)->get(route('creative-desk.dashboard'))->assertOk();
        $sidebar = (string) str($response->getContent())->between('id="sidebar"', '</aside>');
        $creativeDesk = (string) str($sidebar)->between('aria-label="CreativeDesk"', '</nav>');

        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('creative-desk.dashboard'), '/').'"[^>]*aria-current="page"/s', $creativeDesk);
        $this->assertStringContainsString('href="'.route('creative-desk.create-konten.index').'"', $creativeDesk);
        $this->assertStringNotContainsString('sidebar-submenu', $creativeDesk);
        $this->assertStringContainsString('toggleCreativeDeskTheme()', $sidebar);
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
    }

    public function test_performance_dashboard_stays_the_active_analytics_link(): void
    {
        $response = $this->actingAs($this->manager)->get('/dashboard')->assertOk();
        $creativeDesk = (string) str($response->getContent())->between('aria-label="CreativeDesk"', '</nav>');

        $this->assertStringContainsString('href="'.route('creative-desk.dashboard').'"', $creativeDesk);
        $this->assertStringNotContainsString('aria-current="page"', $creativeDesk);
    }
}
