<?php

namespace App\Repositories;

use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Shared query-builder repository for CreativeDesk Dashboard master options and filtered base queries.
 * Keeps kpis and calendar_plans separate and uses whereExists for account/division filters to prevent row duplication.
 */
class CreativeDeskDashboardRepository
{
    /**
     * @var list<string>
     */
    private const CONTENT_DATE_COLUMNS = ['created_date', 'upload_date', 'published_date'];

    /**
     * @var list<string>
     */
    private const CONTENT_DATETIME_COLUMNS = [
        'script_ready_at',
        'talent_done_at',
        'production_done_at',
        'link_at',
        'created_at',
        'updated_at',
    ];

    /**
     * @var list<string>
     */
    private const KPI_DATE_COLUMNS = ['work_date', 'upload_date'];

    /**
     * @var list<string>
     */
    private const CONTENT_STAFF_COLUMNS = ['pic_account_id'];

    private const POSTED_STATUS_SEMANTIC = 'Posted';

    /**
     * Active Apps options from options(key=app), isolated from platforms.
     *
     * @return Collection<int, object>
     */
    public function appOptions(): Collection
    {
        return DB::table('options')
            ->select(['id', 'label', 'category', 'sort', 'archived'])
            ->where('key', CreativeDeskDashboardFilter::OPTION_KEY_APP)
            ->where('archived', false)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * Active Status Produksi options from options(key=creative) for contents.production_status.
     *
     * @return Collection<int, object>
     */
    public function statusOptions(): Collection
    {
        return DB::table('options')
            ->select(['id', 'label', 'semantic', 'sort', 'archived'])
            ->where('key', CreativeDeskDashboardFilter::OPTION_KEY_STATUS)
            ->where('archived', false)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, object>
     */
    public function divisions(): Collection
    {
        return DB::table('divisions')
            ->select(['id', 'code_division', 'name'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Active accounts plus inactive accounts that have history in contents.pic_account_id.
     *
     * @return Collection<int, object>
     */
    public function picOptions(): Collection
    {
        return DB::table('accounts')
            ->leftJoin('divisions', 'divisions.id', '=', 'accounts.division_id')
            ->select([
                'accounts.id',
                'accounts.fullname',
                'accounts.username',
                'accounts.is_active',
                'accounts.division_id',
                'divisions.code_division as division_code',
                'divisions.name as division_name',
            ])
            ->where(function (Builder $query) {
                $query->where('accounts.is_active', true)
                    ->orWhereExists(function (Builder $sub) {
                        $sub->selectRaw('1')
                            ->from('contents')
                            ->whereColumn('contents.pic_account_id', 'accounts.id');
                    });
            })
            ->orderBy('accounts.fullname')
            ->orderBy('accounts.id')
            ->get();
    }

    /**
     * Filtered base query for contents. Does not filter out inactive accounts.
     */
    public function contentsQuery(
        CreativeDeskDashboardFilter $filter,
        ?string $dateColumn = 'created_date',
        bool $includeArchived = false,
    ): Builder {
        $query = DB::table('contents');

        if (! $includeArchived) {
            $query->where('contents.archived', false);
        }

        if ($dateColumn !== null) {
            $this->applyContentPeriod($query, $dateColumn, $filter);
        }

        return $this->applyContentDimensions($query, $filter);
    }

    /**
     * Filtered base query for kpis. Never joined with calendar_plans and never excludes inactive accounts.
     */
    public function kpisQuery(
        CreativeDeskDashboardFilter $filter,
        ?string $dateColumn = 'work_date',
    ): Builder {
        $query = DB::table('kpis');

        if ($dateColumn !== null) {
            if (! in_array($dateColumn, self::KPI_DATE_COLUMNS, true)) {
                throw new InvalidArgumentException("Kolom tanggal KPI tidak didukung: {$dateColumn}");
            }

            $this->applyDatePeriod($query, "kpis.{$dateColumn}", $filter);
        }

        return $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('kpis.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('kpis.type', $filter->types))
            ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn('kpis.user_id', $filter->picIds))
            ->when($filter->divisionIds !== [], function (Builder $q) use ($filter) {
                // Semi-join keeps grain one row per kpis.id and retains inactive accounts.
                $q->whereExists(function (Builder $sub) use ($filter) {
                    $sub->selectRaw('1')
                        ->from('accounts')
                        ->whereColumn('accounts.id', 'kpis.user_id')
                        ->whereIn('accounts.division_id', $filter->divisionIds);
                });
            });
    }

    /**
     * Filtered base query for calendar_plans. Only period, apps, and types apply to its (app, type, date) grain.
     */
    public function calendarPlansQuery(
        CreativeDeskDashboardFilter $filter,
        bool $applyPeriod = true,
    ): Builder {
        $query = DB::table('calendar_plans');

        if ($applyPeriod) {
            $this->applyDatePeriod($query, 'calendar_plans.date', $filter);
        }

        return $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('calendar_plans.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('calendar_plans.type', $filter->types));
    }

    /**
     * Filtered base query for calendar_plan_divisions. Period, apps, types, and division_ids apply.
     */
    public function calendarPlanDivisionsQuery(
        CreativeDeskDashboardFilter $filter,
        bool $applyPeriod = true,
    ): Builder {
        $query = DB::table('calendar_plan_divisions');

        if ($applyPeriod) {
            $this->applyDatePeriod($query, 'calendar_plan_divisions.date', $filter);
        }

        return $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('calendar_plan_divisions.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('calendar_plan_divisions.type', $filter->types))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('calendar_plan_divisions.division_id', $filter->divisionIds));
    }

    /**
     * Filtered base query for events. Content-level filters use whereExists to avoid row duplication.
     */
    public function eventsQuery(
        CreativeDeskDashboardFilter $filter,
        bool $applyPeriod = true,
        bool $includeArchivedContents = true,
    ): Builder {
        $query = DB::table('events');

        if ($applyPeriod) {
            $this->applyDateTimePeriod($query, 'events.at', $filter);
        }

        $needsContentScope = $filter->apps !== []
            || $filter->types !== []
            || $filter->statuses !== []
            || $filter->picIds !== []
            || $filter->divisionIds !== []
            || ! $includeArchivedContents;

        if ($needsContentScope) {
            $query->whereExists(function (Builder $sub) use ($filter, $includeArchivedContents) {
                $sub->selectRaw('1')
                    ->from('contents')
                    ->whereColumn('contents.id', 'events.content_id');

                if (! $includeArchivedContents) {
                    $sub->where('contents.archived', false);
                }

                $this->applyContentDimensions($sub, $filter);
            });
        }

        return $query;
    }

    /**
     * Period on upload_date; contents without a deadline fall back to created_date.
     */
    public function applyUploadDatePeriodWithCreatedFallback(Builder $query, CreativeDeskDashboardFilter $filter): Builder
    {
        return $query->where(function (Builder $q) use ($filter) {
            $q->where(fn (Builder $w) => $this->applyDatePeriod($w, 'contents.upload_date', $filter))
                ->orWhere(function (Builder $w) use ($filter) {
                    $w->whereNull('contents.upload_date');
                    $this->applyDatePeriod($w, 'contents.created_date', $filter);
                });
        });
    }

    /**
     * Workflow option semantics keyed by [options.key][options.id] for creative.
     *
     * @return array<string, array<string, string>>
     */
    public function workflowOptionSemantics(): array
    {
        $rows = DB::table('options')
            ->whereIn('key', [
                CreativeDeskDashboardFilter::OPTION_KEY_STATUS,
            ])
            ->get(['id', 'key', 'semantic']);

        $map = [
            CreativeDeskDashboardFilter::OPTION_KEY_STATUS => [],
        ];

        foreach ($rows as $row) {
            $map[(string) $row->key][(string) $row->id] = (string) $row->semantic;
        }

        return $map;
    }

    /**
     * Option IDs for creative Posted status resolved via semantic instead of hardcoded IDs or labels.
     *
     * @return list<string>
     */
    public function postedStatusOptionIds(): array
    {
        return DB::table('options')
            ->where('key', CreativeDeskDashboardFilter::OPTION_KEY_STATUS)
            ->where('semantic', self::POSTED_STATUS_SEMANTIC)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    /**
     * Exclude contents whose Status Produksi is Posted (regardless of stored published_date).
     */
    public function applyNotPostedStatus(Builder $query): Builder
    {
        $postedIds = $this->postedStatusOptionIds();

        if ($postedIds !== []) {
            $query->whereNotIn('contents.production_status', $postedIds);
        }

        return $query;
    }

    /**
     * Account rows with optional division metadata ordered by fullname then id (retains inactive accounts).
     *
     * @param  list<int>  $accountIds
     * @return Collection<int, object>
     */
    public function accountsByIds(array $accountIds): Collection
    {
        if ($accountIds === []) {
            return collect();
        }

        return DB::table('accounts')
            ->leftJoin('divisions', 'divisions.id', '=', 'accounts.division_id')
            ->whereIn('accounts.id', $accountIds)
            ->select([
                'accounts.id',
                'accounts.fullname',
                'accounts.username',
                'accounts.is_active',
                'accounts.division_id',
                'divisions.code_division as division_code',
                'divisions.name as division_name',
            ])
            ->orderBy('accounts.fullname')
            ->orderBy('accounts.id')
            ->get();
    }

    /**
     * Filtered base query for KPI realization on contents without production_status distortion.
     * Includes archived Posted contents, requires non-null $dateColumn in period, and when $staffColumn
     * is given, applies pic_ids and division_ids to contents.pic_account_id and contents.pic_division_id.
     */
    public function contentsForKpiQuery(
        CreativeDeskDashboardFilter $filter,
        string $dateColumn = 'upload_date',
        ?string $staffColumn = null,
    ): Builder {
        $query = DB::table('contents')
            ->whereNotNull("contents.{$dateColumn}");

        $this->applyContentPeriod($query, $dateColumn, $filter);

        $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types));

        if ($staffColumn !== null) {
            if (! in_array($staffColumn, self::CONTENT_STAFF_COLUMNS, true)) {
                throw new InvalidArgumentException("Kolom akun contents tidak didukung: {$staffColumn}");
            }

            $qualifiedStaff = "contents.{$staffColumn}";
            $query->whereNotNull($qualifiedStaff)
                ->whereNotNull('contents.pic_division_id')
                ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn($qualifiedStaff, $filter->picIds))
                ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));
        }

        return $query;
    }

    /**
     * PIC Produksi assignment events (events.field = pic_account_id) in the period joined 1:1 to their content.
     * pic_ids applies to the assigned account (events.to_value), not the current PIC; division_ids applies to
     * contents.pic_division_id. Archived contents stay in because the assignment already happened.
     */
    public function picAssignmentEventsQuery(CreativeDeskDashboardFilter $filter): Builder
    {
        $query = DB::table('events')
            ->join('contents', 'contents.id', '=', 'events.content_id')
            ->where('events.field', 'pic_account_id')
            ->whereNotNull('events.to_value');

        $this->applyDateTimePeriod($query, 'events.at', $filter);

        return $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn('events.to_value', array_map('strval', $filter->picIds)))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));
    }

    /**
     * Contents (upload_date in period, created_date fallback) whose current PIC has no matching assignment event,
     * so they cannot appear in an assignment count. Reported instead of rebuilt from the current PIC.
     */
    public function countContentsWithoutPicAssignmentHistory(CreativeDeskDashboardFilter $filter): int
    {
        $query = DB::table('contents')
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_account_id', $filter->picIds))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds))
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')
                ->from('events')
                ->whereColumn('events.content_id', 'contents.id')
                ->where('events.field', 'pic_account_id')
                ->whereColumn('events.to_value', 'contents.pic_account_id'));

        return $this->applyUploadDatePeriodWithCreatedFallback($query, $filter)->count();
    }

    private function applyContentPeriod(Builder $query, string $dateColumn, CreativeDeskDashboardFilter $filter): void
    {
        if (in_array($dateColumn, self::CONTENT_DATE_COLUMNS, true)) {
            $this->applyDatePeriod($query, "contents.{$dateColumn}", $filter);

            return;
        }

        if (in_array($dateColumn, self::CONTENT_DATETIME_COLUMNS, true)) {
            $this->applyDateTimePeriod($query, "contents.{$dateColumn}", $filter);

            return;
        }

        throw new InvalidArgumentException("Kolom tanggal contents tidak didukung: {$dateColumn}");
    }

    private function applyContentDimensions(Builder $query, CreativeDeskDashboardFilter $filter): Builder
    {
        return $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->statuses !== [], fn (Builder $q) => $q->whereIn('contents.production_status', $filter->statuses))
            ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_account_id', $filter->picIds))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));
    }

    /**
     * Half-open [dateFrom, nextDay) keeps DATE indexes usable and matches both MySQL DATE and SQLite text dates.
     */
    private function applyDatePeriod(Builder $query, string $column, CreativeDeskDashboardFilter $filter): void
    {
        $query->where($column, '>=', $filter->dateFrom());

        $nextDay = $filter->nextDayDateString();
        if ($nextDay !== null) {
            $query->where($column, '<', $nextDay);
        }
    }

    private function applyDateTimePeriod(Builder $query, string $column, CreativeDeskDashboardFilter $filter): void
    {
        $query->whereBetween($column, [
            $filter->startAtString(),
            $filter->endAtString(),
        ]);
    }
}
