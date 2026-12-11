<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateKontenPageTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->firstOrFail();
        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
    }

    public function test_guest_cannot_open_create_konten(): void
    {
        $this->get('/creative-desk/create-konten')->assertRedirect(route('login'));
    }

    public function test_authenticated_roles_can_open_create_konten_with_worksheet_form_and_detail_views(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->assertOk()
                ->assertSee('CreativeDesk')
                ->assertSee('Create Konten')
                ->assertSee('toggleCreativeDeskTheme()', false)
                ->assertSee('x-data="createKonten"', false)
                ->assertSee('Status Produksi')
                ->assertSee('Video')
                ->assertSee('Carousel')
                ->assertSee('Singlepost')
                ->assertSee('Caption TikTok')
                ->assertSee('Caption Instagram')
                ->assertSee('Resume konten')
                ->assertSee('Riwayat Konten')
                ->assertSee('Tutup tanpa menyimpan?')
                ->assertSee('Hapus baris?')
                ->assertSee('Muat Ulang')
                ->assertSee('Pilih PIC Produksi')
                ->assertSee('Tidak ada kandidat PIC Produksi yang tersedia')
                ->assertSee('Ubah Status Produksi')
                ->assertSee('Talent (Model / On-Camera)')
                ->assertSee('Kelola Link Hasil')
                ->assertSee('URL Link Hasil')
                ->assertSee('updateContentProductionStatus(', false)
                ->assertSee('ck-deadline-dialog-title', false)
                ->assertSee('ck-edit-deadline-input', false)
                ->assertSee('ck-edit-deadline-reason', false)
                ->assertSee('ck-edit-link-input', false)
                ->assertSee('Pilih PIC Produksi pada Edit Konten')
                ->assertSee('Alasan perubahan deadline')
                ->assertSee('Deadline pertama kali ditetapkan');

            $html = $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->getContent();

            $this->assertSame(
                2,
                preg_match_all('/<template\s+x-if="!item\.archived">[\s\S]*?@click="openEdit\(item\)"[\s\S]*?<\/template>/', $html),
                'Worksheet Edit buttons on desktop and mobile must be hidden for archived content.',
            );
        }
    }
}
