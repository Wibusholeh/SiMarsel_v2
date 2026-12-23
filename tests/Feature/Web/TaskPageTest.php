<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskPageTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
    }

    public function test_guest_cannot_open_tasklist(): void
    {
        $this->get('/tasks')->assertRedirect(route('login'));
    }

    public function test_every_role_can_open_tasklist_with_all_views(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            $this->actingAs($account)
                ->get('/tasks')
                ->assertOk()
                ->assertSee('Tasklist')
                ->assertSee('x-data="tasklist"', false)
                ->assertSeeInOrder(['Total Tugas', 'Sedang Berjalan', 'Terlambat', 'Jatuh Tempo Hari Ini'])
                ->assertSeeInOrder(['Completed', 'Belum Selesai', 'Urgent', 'Tingkat penyelesaian'])
                ->assertSee('data-metric="on_process"', false)
                ->assertSee('x-for="item in statusSummary"', false)
                ->assertSee('Lihat Detail')
                ->assertSee('Cari judul tugas')
                ->assertSee('Atur Ulang Filter')
                ->assertSee(':disabled="!hasActiveFilter && !hasPeriodConfiguration" @click="resetFilters()"', false)
                ->assertSee('x-data="taskTimeline"', false)
                ->assertSee('id="timeline-division"', false)
                ->assertSee('Agenda internal')
                ->assertSee("x-show=\"view === 'board' || view === 'table'\"", false)
                ->assertSee('id="task-period-year" type="number"', false)
                ->assertSee('data-applied-period', false)
                ->assertSee('id="task-pic"', false)
                ->assertSee('Semua PIC')
                ->assertSee('x-cloak novalidate', false)
                ->assertDontSee('Tampilan UI saja')
                ->assertDontSee('periodYears', false)
                ->assertSee('x-data="taskCalendar"', false)
                ->assertSee('data-role-access', false)
                ->assertSee('data-task-scope', false)
                ->assertSee('data-read-only-notice', false)
                ->assertSee('Hapus Tugas')
                ->assertSee('x-show="evidence.can_delete === true && confirmingEvidenceId !== evidence.id"', false)
                ->assertSee('@click="removeEvidence(evidence)"', false)
                ->assertSee('Hapus evidence ini?')
                ->assertSee('data-task-evidence', false)
                ->assertSee('data-evidence-empty', false)
                ->assertSee('data-evidence-lock', false)
                ->assertSee('Pilih atau seret file ke sini')
                ->assertSee('data-task-comments', false)
                ->assertSee('x-text="comment.content"', false)
                ->assertSee('Belum ada komentar.')
                ->assertSee('x-show="confirmingEvidenceId === evidence.id && evidence.can_delete === true"', false)
                ->assertSee('x-text="calendarScopeLabel"', false)
                ->assertSee('canOpenEventTask(picked.item)', false)
                ->assertSee('@click="choose(cell.iso)"', false)
                ->assertSee('data-calendar-task', false)
                ->assertSee('data-task-preview', false)
                ->assertSee('@click="openPreviewDetail()"', false)
                ->assertSee('Belum ada PIC')
                ->assertSee('x-if="pickedVisible"', false)
                ->assertSee('x-data="taskDetail"', false)
                ->assertSee('Belum ada tugas yang tersedia.')
                ->assertSee('Tidak ada tugas yang sesuai dengan filter.')
                ->assertSee('Tidak ada deadline tugas pada tanggal ini.')
                ->assertSee('Menunggu pengerjaan Back End');
        }
    }

    public function test_status_counts_are_in_the_summary_above_every_view(): void
    {
        // The summary sits before the view containers, so it stays visible in Board, Table, Timeline, and Calendar.
        $this->actingAs($this->manager)
            ->get('/tasks')
            ->assertOk()
            ->assertSeeInOrder([
                'aria-labelledby="task-summary-title"',
                'data-status-summary',
                'x-for="item in statusSummary"',
                'aria-label="Tampilan dan filter tugas"',
                'x-show="view === \'board\'"',
                'x-show="view === \'table\'"',
                'x-show="view === \'timeline\'"',
                'x-show="view === \'calendar\'"',
            ], false);
    }

    public function test_board_has_six_workflow_columns_and_table_follows_review_column_order(): void
    {
        $this->actingAs($this->manager)
            ->get('/tasks')
            ->assertOk()
            ->assertSee('x-for="column in statuses"', false)
            ->assertSee('data-task-card', false)
            ->assertSeeInOrder(['Judul Tugas', 'Status', 'Prioritas', 'PIC', 'Deadline', 'Divisi', 'Aksi']);
    }

    public function test_create_task_form_lists_required_fields_without_points(): void
    {
        $this->actingAs($this->manager)
            ->get('/tasks')
            ->assertOk()
            ->assertSee('Buat Tugas')
            ->assertSee('x-data="taskCreateForm"', false)
            ->assertSeeInOrder(['Judul Tugas', 'Deskripsi', 'Kategori Pekerjaan', 'Keterangan Jenis Pekerjaan', 'Platform', 'Prioritas', 'Target Divisi', 'PIC', 'Tanggal Mulai', 'Deadline'])
            ->assertDontSee('Kewajiban QA')
            ->assertDontSee('Status Awal')
            ->assertDontSee('Poin');
    }

    public function test_sidebar_links_tasklist_for_every_role(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            $this->actingAs($account)
                ->get('/tasks')
                ->assertOk()
                ->assertSee('href="'.route('tasks.index').'"', false)
                ->assertSee('aria-current="page"', false);
        }
    }
}
