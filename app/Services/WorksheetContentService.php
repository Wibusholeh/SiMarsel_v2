<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Content;
use App\Models\Option;
use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorksheetContentService
{
    /**
     * @var list<string>
     */
    private const UPDATABLE_FIELDS = [
        'title',
        'app',
        'type_no',
        'created_date',
        'production_start_date',
        'priority',
        'notes',
        'sheet',
    ];

    /**
     * Status Produksi semantics owned by PATCH /production-status because they set production_done_at, published_date, and KPI credit.
     *
     * @var list<string>
     */
    private const STATUS_ENDPOINT_ONLY_SEMANTICS = ['Ready', 'Posted'];

    private const TYPE_NO_ATTEMPTS = 3;

    /** Worksheet-only deadline filter value: contents that have no deadline (upload_date) yet. */
    public const DEADLINE_NONE = 'none';

    public function __construct(
        private ContentWorkflowService $workflowService,
        private CreativeDeskDashboardRepository $dashboardRepository,
        private CreativeDeskDashboardDeadlineService $deadlineService,
        private CreativeDeskDashboardProductionQueueService $queueService,
    ) {}

    /**
     * Paginated list of active (non-archived) Worksheet contents using the shared SAV-16 filter contract.
     * Period defaults to contents.created_date. A Dashboard deadline link filters contents.upload_date of non-Posted
     * contents and a queue_group link follows the Production Queue grouping, so Worksheet matches the indicator counts.
     * A pic_metric link follows the PIC contribution definitions instead and includes archived contents.
     *
     * @param  array{0: ?string, 1: ?string}  $deadlinePeriod
     * @return LengthAwarePaginator<int, Content>
     */
    public function list(
        CreativeDeskDashboardFilter $filter,
        int $perPage,
        ?string $deadline = null,
        ?string $queueGroup = null,
        array $deadlinePeriod = [null, null],
        ?string $picMetric = null,
        ?string $search = null,
    ): LengthAwarePaginator {
        $query = Content::query()
            ->when($picMetric === null, fn (Builder $q) => $q->forWorksheet(), fn (Builder $q) => $q->withWorksheetRelations())
            ->with(['pic.division', 'picDivision']);

        if ($picMetric !== null) {
            $this->applyPicMetricLink($query, $filter, $picMetric);
        } elseif ($deadline === self::DEADLINE_NONE) {
            $this->applyWithoutDeadline($query, $filter);
        } elseif ($deadline !== null) {
            $this->applyDeadlineLink($query, $deadline, $deadlinePeriod);
        } elseif ($queueGroup !== null) {
            $query->whereIn('contents.production_status', $this->queueService->statusOptionIdsForGroup($queueGroup));
            $this->dashboardRepository->applyUploadDatePeriodWithCreatedFallback($query->getQuery(), $filter);
        } else {
            $this->applyCreatedDatePeriod($query, $filter);
        }

        $query
            ->when($search !== null, fn (Builder $q) => $q->whereRaw(
                "contents.title LIKE ? ESCAPE '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%'],
            ))
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->statuses !== [], fn (Builder $q) => $q->whereIn('contents.production_status', $filter->statuses))
            ->when($filter->picIds !== [] && $picMetric !== 'assigned', fn (Builder $q) => $q->whereIn('contents.pic_account_id', $filter->picIds))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));

        return $query
            ->orderByDesc('contents.created_date')
            ->orderByDesc('contents.id')
            ->paginate($perPage);
    }

    /**
     * Period on contents.created_date, half-open [dateFrom, nextDay) (uses contents_created_date_index).
     *
     * @param  Builder<Content>  $query
     */
    private function applyCreatedDatePeriod(Builder $query, CreativeDeskDashboardFilter $filter): void
    {
        $query->where('contents.created_date', '>=', $filter->dateFrom());

        $nextDay = $filter->nextDayDateString();
        if ($nextDay !== null) {
            $query->where('contents.created_date', '<', $nextDay);
        }
    }

    /**
     * Non-Posted contents that have no deadline yet. They have no upload_date to filter on, so the period is created_date.
     *
     * @param  Builder<Content>  $query
     */
    private function applyWithoutDeadline(Builder $query, CreativeDeskDashboardFilter $filter): void
    {
        $query->whereNull('contents.upload_date');
        $this->dashboardRepository->applyNotPostedStatus($query->getQuery());
        $this->applyCreatedDatePeriod($query, $filter);
    }

    /**
     * Category range from the Dashboard deadline service, narrowed by an explicit period, over non-Posted contents.
     *
     * @param  Builder<Content>  $query
     * @param  array{0: ?string, 1: ?string}  $period
     */
    private function applyDeadlineLink(Builder $query, string $deadline, array $period): void
    {
        [$categoryFrom, $categoryTo] = $this->deadlineService->categoryRange($deadline);
        $from = collect([$categoryFrom, $period[0]])->filter()->max();
        $to = collect([$categoryTo, $period[1]])->filter()->min();

        $query->whereNotNull('contents.upload_date')
            ->when($from !== null, fn (Builder $q) => $q->where('contents.upload_date', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('contents.upload_date', '<=', $to));

        $this->dashboardRepository->applyNotPostedStatus($query->getQuery());
    }

    /**
     * PIC contribution drilldown, same definitions as CreativeDeskDashboardPicContributionService:
     * assigned matches assignment events in the period regardless of the current PIC, completed matches
     * currently Posted contents by upload_date. Archived contents stay in for both metrics.
     *
     * @param  Builder<Content>  $query
     */
    private function applyPicMetricLink(Builder $query, CreativeDeskDashboardFilter $filter, string $picMetric): void
    {
        if ($picMetric === 'assigned') {
            $query->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('events')
                ->whereColumn('events.content_id', 'contents.id')
                ->where('events.field', 'pic_account_id')
                ->whereNotNull('events.to_value')
                ->whereBetween('events.at', [$filter->startAtString(), $filter->endAtString()])
                ->when($filter->picIds !== [], fn ($w) => $w->whereIn('events.to_value', array_map('strval', $filter->picIds))));

            return;
        }

        $query->whereIn('contents.production_status', $this->dashboardRepository->postedStatusOptionIds())
            ->whereNotNull('contents.pic_account_id')
            ->whereNotNull('contents.pic_division_id')
            ->where('contents.upload_date', '>=', $filter->dateFrom())
            ->when($filter->nextDayDateString() !== null, fn (Builder $q) => $q->where('contents.upload_date', '<', $filter->nextDayDateString()));
    }

    /**
     * Load full Worksheet detail including active/archived status and existing workflow histories.
     */
    public function show(Content $content): Content
    {
        $content->load([
            'appOption',
            'talentStatusOption',
            'talentNameOption',
            'productionStatusOption',
            'marketingUser',
            'pic.division',
            'picDivision',
            'publisher',
        ]);

        return $this->workflowService->show($content);
    }

    /**
     * Create a new Worksheet content. Missing initial statuses default by master semantic, the PIC and the optional
     * first deadline are stored in the same transaction, and a missing type_no takes the next number of its type.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Account $actor): Content
    {
        $autoNumber = ! isset($data['type_no']);

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Content => $this->insertContent($data, $actor));
            } catch (UniqueConstraintViolationException) {
                // Concurrent Create took the same (type, type_no); retry only when the number was auto-assigned.
                if ($autoNumber && $attempt < self::TYPE_NO_ATTEMPTS) {
                    continue;
                }

                throw ValidationException::withMessages([
                    'type_no' => ['Nomor konten sudah digunakan pada tipe yang sama.'],
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function insertContent(array $data, Account $actor): Content
    {
        $type = (string) $data['type'];

        $productionStatus = $this->initialOptionId('creative', 'production_status', $data['production_status'] ?? null, 'Script');
        $creativeSemantic = $this->assertInitialProductionStatusAllowed($productionStatus);

        $attributes = [
            'title' => trim((string) $data['title']),
            'app' => (string) $data['app'],
            'type' => $type,
            'type_no' => $data['type_no'] ?? ((int) Content::query()->where('type', $type)->max('type_no') + 1),
            'created_date' => $data['created_date']
                ?? CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->toDateString(),
            'production_start_date' => $data['production_start_date'] ?? null,
            'production_status' => $productionStatus,
            'pic_account_id' => (int) $data['pic_account_id'],
            'pic_division_id' => (int) $data['pic_division_id'],
            'talent_status' => $data['talent_status'] ?? null,
            'priority' => $data['priority'] ?? 'priority:1',
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : null,
            'sheet' => array_key_exists('sheet', $data) ? $data['sheet'] : null,
            'archived' => false,
            'revision' => 1,
        ];

        $content = new Content($attributes);
        $this->workflowService->syncScriptReadyAt($content, $creativeSemantic);
        $content->save();

        $this->workflowService->recordPicAssignment($content, null, $content->pic_account_id, $actor);

        if (isset($data['upload_date'])) {
            $this->workflowService->updateDeadline($content, (string) $data['upload_date'], null, $actor);
        }

        return $this->show($content->fresh());
    }

    /**
     * The client value when sent, otherwise the first active master option (optionally of a semantic) of the key.
     */
    private function initialOptionId(string $key, string $field, ?string $given, ?string $semantic = null): string
    {
        if ($given !== null && $given !== '') {
            return $given;
        }

        $id = Option::query()
            ->forKey($key)
            ->active()
            ->when($semantic !== null, fn (Builder $q) => $q->where('semantic', $semantic))
            ->value('id');

        if ($id === null) {
            throw ValidationException::withMessages([
                $field => ['Status awal belum tersedia di master. Hubungi admin.'],
            ]);
        }

        return (string) $id;
    }

    /**
     * Partially update only fields included in the validated payload; archived contents are read-only.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Content $content, array $data): Content
    {
        return DB::transaction(function () use ($content, $data): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);

            if ($locked->archived) {
                throw ValidationException::withMessages([
                    'content' => ['Konten sudah diarsipkan dan tidak dapat diubah.'],
                ]);
            }

            $updates = array_intersect_key($data, array_flip(self::UPDATABLE_FIELDS));

            if (array_key_exists('title', $updates)) {
                $updates['title'] = trim((string) $updates['title']);
            }

            if ($updates !== []) {
                $locked->forceFill($updates)->save();
            }

            return $this->show($locked->fresh());
        });
    }

    /**
     * A new content may start at any Status Produksi except Ready/Posted, which belong to the status endpoint.
     */
    private function assertInitialProductionStatusAllowed(string $productionStatus): ?string
    {
        $semantic = Option::query()
            ->where('key', 'creative')
            ->where('id', $productionStatus)
            ->value('semantic');

        if (in_array((string) $semantic, self::STATUS_ENDPOINT_ONLY_SEMANTICS, true)) {
            throw ValidationException::withMessages([
                'production_status' => ['Konten baru tidak dapat langsung berstatus Ready atau Posted; ubah lewat PATCH /api/creative-desk/contents/{content}/production-status.'],
            ]);
        }

        return $semantic === null ? null : (string) $semantic;
    }
}
