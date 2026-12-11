<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardKpiService
{
    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Aggregate calendar plan KPI and per-staff individual KPI separately without joining target sources.
     *
     * @return array<string, mixed>
     */
    public function summarize(CreativeDeskDashboardFilter $filter): array
    {
        return [
            'filter' => $filter->toArray(),
            'calendar' => $this->calendarMetrics($filter),
            'divisions' => $this->divisionMetrics($filter),
            'individual' => $this->individualMetrics($filter),
        ];
    }

    /**
     * Summarize allocated target (calendar_plan_divisions) and Posted realization per Creative/Marketing division from contents.pic_division_id.
     *
     * @return list<array<string, mixed>>
     */
    private function divisionMetrics(CreativeDeskDashboardFilter $filter): array
    {
        $eligibleDivisions = $this->repository->divisions()
            ->filter(function (object $division): bool {
                $code = $division->code_division !== null ? (string) $division->code_division : null;

                return CreativeDeskDashboardFilter::isMarketingDivision($code)
                    || CreativeDeskDashboardFilter::isCreativeDivision($code);
            })
            ->when($filter->divisionIds !== [], fn ($collection) => $collection->filter(
                fn (object $division): bool => in_array((int) $division->id, $filter->divisionIds, true),
            ))
            ->values();

        if ($eligibleDivisions->isEmpty()) {
            return [];
        }

        $eligibleIds = $eligibleDivisions->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $targetsByDivision = $this->repository
            ->calendarPlanDivisionsQuery($filter)
            ->whereIn('calendar_plan_divisions.division_id', $eligibleIds)
            ->select('calendar_plan_divisions.division_id')
            ->selectRaw('COUNT(calendar_plan_divisions.amount) as row_count, SUM(calendar_plan_divisions.amount) as total_amount')
            ->groupBy('calendar_plan_divisions.division_id')
            ->get()
            ->keyBy('division_id');

        $postedIds = $this->repository->postedStatusOptionIds();
        $realizationsByDivision = [];

        if ($postedIds !== []) {
            $realizationsByDivision = $this->repository
                ->contentsForKpiQuery($filter, dateColumn: 'upload_date')
                ->whereIn('contents.production_status', $postedIds)
                ->whereIn('contents.pic_division_id', $eligibleIds)
                ->select('contents.pic_division_id as division_id')
                ->selectRaw('COUNT(DISTINCT contents.id) as total')
                ->groupBy('contents.pic_division_id')
                ->pluck('total', 'division_id')
                ->map(fn ($count): int => (int) $count)
                ->all();
        }

        $items = [];
        foreach ($eligibleDivisions as $division) {
            $divisionId = (int) $division->id;
            $targetRow = $targetsByDivision->get($divisionId);
            $hasTarget = $targetRow !== null && (int) $targetRow->row_count > 0;
            $target = $hasTarget ? (int) $targetRow->total_amount : null;
            $realization = $postedIds === [] ? null : ($realizationsByDivision[$divisionId] ?? 0);

            $items[] = [
                'division' => [
                    'id' => $divisionId,
                    'code_division' => (string) $division->code_division,
                    'name' => (string) $division->name,
                ],
                ...$this->calculateMetrics($target, $realization),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function calendarMetrics(CreativeDeskDashboardFilter $filter): array
    {
        $planAggregate = $this->repository
            ->calendarPlansQuery($filter)
            ->selectRaw('COUNT(calendar_plans.amount) as non_null_count, SUM(calendar_plans.amount) as total_amount')
            ->first();

        $target = $planAggregate !== null && (int) $planAggregate->non_null_count > 0
            ? (int) $planAggregate->total_amount
            : null;

        $postedIds = $this->repository->postedStatusOptionIds();
        // Missing Posted master option means realization cannot be computed (null), distinct from 0 matching contents.
        $realization = $postedIds === []
            ? null
            : (int) $this->repository
                ->contentsForKpiQuery($filter, dateColumn: 'upload_date')
                ->whereIn('contents.production_status', $postedIds)
                ->selectRaw('COUNT(DISTINCT contents.id) as total')
                ->value('total');

        return $this->calculateMetrics($target, $realization);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function individualMetrics(CreativeDeskDashboardFilter $filter): array
    {
        $kpiRows = $this->repository
            ->kpisQuery($filter, dateColumn: 'work_date')
            ->select(['kpis.user_id', 'kpis.kpi_type'])
            ->selectRaw('COUNT(kpis.amount) as non_null_count, SUM(kpis.amount) as total_amount')
            ->groupBy('kpis.user_id', 'kpis.kpi_type')
            ->get();

        // Key targets by (account_id, kpi_type) so historical realization follows the stored target type even after division transfer.
        $targetsByAccount = [];
        foreach ($kpiRows as $row) {
            $accountId = (int) $row->user_id;
            $kpiType = (string) $row->kpi_type;
            $hasTarget = (int) $row->non_null_count > 0;
            $targetsByAccount[$accountId][$kpiType] = [
                'has_target' => $hasTarget,
                'target' => $hasTarget ? (int) $row->total_amount : null,
            ];
        }

        $kpiTypeByDivisionId = [];
        foreach ($this->repository->divisions() as $division) {
            $code = $division->code_division !== null ? (string) $division->code_division : null;

            if (CreativeDeskDashboardFilter::isMarketingDivision($code)) {
                $kpiTypeByDivisionId[(int) $division->id] = CreativeDeskDashboardFilter::KPI_TYPE_MARKETING;
            } elseif (CreativeDeskDashboardFilter::isCreativeDivision($code)) {
                $kpiTypeByDivisionId[(int) $division->id] = CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE;
            }
        }

        $postedIds = $this->repository->postedStatusOptionIds();
        $marketingRealizations = [];
        $creativeRealizations = [];

        if ($postedIds !== [] && $kpiTypeByDivisionId !== []) {
            $realizationRows = $this->repository
                ->contentsForKpiQuery($filter, dateColumn: 'upload_date', staffColumn: 'pic_account_id')
                ->whereIn('contents.production_status', $postedIds)
                ->select(['contents.pic_account_id as account_id', 'contents.pic_division_id as division_id'])
                ->selectRaw('COUNT(DISTINCT contents.id) as total')
                ->groupBy('contents.pic_account_id', 'contents.pic_division_id')
                ->get();

            foreach ($realizationRows as $row) {
                $accountId = (int) $row->account_id;
                $divisionId = (int) $row->division_id;
                $kpiType = $kpiTypeByDivisionId[$divisionId] ?? null;

                if ($kpiType === CreativeDeskDashboardFilter::KPI_TYPE_MARKETING) {
                    $marketingRealizations[$accountId] = ($marketingRealizations[$accountId] ?? 0) + (int) $row->total;
                } elseif ($kpiType === CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE) {
                    $creativeRealizations[$accountId] = ($creativeRealizations[$accountId] ?? 0) + (int) $row->total;
                }
            }
        }

        $candidateIds = array_values(array_unique(array_map('intval', array_merge(
            array_keys($targetsByAccount),
            array_keys($marketingRealizations),
            array_keys($creativeRealizations),
        ))));

        if ($candidateIds === []) {
            return [];
        }

        $items = [];
        foreach ($this->repository->accountsByIds($candidateIds) as $account) {
            $accountId = (int) $account->id;
            $accountTargets = $targetsByAccount[$accountId] ?? [];

            $kpiTypes = $this->orderedKpiTypesForAccount(
                array_keys($accountTargets),
                ($marketingRealizations[$accountId] ?? 0) > 0,
                ($creativeRealizations[$accountId] ?? 0) > 0,
            );

            $division = $account->division_id !== null ? [
                'id' => (int) $account->division_id,
                'code_division' => (string) $account->division_code,
                'name' => (string) $account->division_name,
            ] : null;

            foreach ($kpiTypes as $kpiType) {
                $targetRow = $accountTargets[$kpiType] ?? null;
                $hasTarget = $targetRow !== null && $targetRow['has_target'];
                $target = $hasTarget ? $targetRow['target'] : null;

                $realization = match ($kpiType) {
                    CreativeDeskDashboardFilter::KPI_TYPE_MARKETING => $marketingRealizations[$accountId] ?? 0,
                    CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE => $creativeRealizations[$accountId] ?? 0,
                    default => null,
                };

                if (! $hasTarget && ($realization === null || $realization === 0)) {
                    continue;
                }

                $items[] = [
                    'account_id' => $accountId,
                    'fullname' => (string) $account->fullname,
                    'username' => (string) $account->username,
                    'is_active' => (bool) $account->is_active,
                    'division' => $division,
                    'kpi_type' => $kpiType !== '' ? $kpiType : null,
                    ...$this->calculateMetrics($target, $realization),
                ];
            }
        }

        return $items;
    }

    /**
     * Order known KPI types deterministically (marketing, then creative), followed by any unexpected stored types.
     *
     * @param  list<string>  $targetTypes
     * @return list<string>
     */
    private function orderedKpiTypesForAccount(
        array $targetTypes,
        bool $hasMarketingRealization,
        bool $hasCreativeRealization,
    ): array {
        $present = array_fill_keys($targetTypes, true);

        if ($hasMarketingRealization) {
            $present[CreativeDeskDashboardFilter::KPI_TYPE_MARKETING] = true;
        }

        if ($hasCreativeRealization) {
            $present[CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE] = true;
        }

        $ordered = [];
        foreach (CreativeDeskDashboardFilter::KPI_TYPES as $knownType) {
            if (isset($present[$knownType])) {
                $ordered[] = $knownType;
                unset($present[$knownType]);
            }
        }

        $extraTypes = array_keys($present);
        sort($extraTypes, SORT_STRING);

        return array_merge($ordered, $extraTypes);
    }

    /**
     * @return array{
     *     target: ?int,
     *     target_status: string,
     *     realization: ?int,
     *     achievement: ?float,
     *     difference: ?int,
     *     remaining: ?int,
     * }
     */
    private function calculateMetrics(?int $target, ?int $realization): array
    {
        $targetStatus = match (true) {
            $target === null => 'unavailable',
            $target === 0 => 'zero',
            default => 'available',
        };

        if ($target === null || $realization === null) {
            return [
                'target' => $target,
                'target_status' => $targetStatus,
                'realization' => $realization,
                'achievement' => null,
                'difference' => null,
                'remaining' => null,
            ];
        }

        return [
            'target' => $target,
            'target_status' => $targetStatus,
            'realization' => $realization,
            'achievement' => $target > 0 ? round(($realization / $target) * 100, 2) : null,
            'difference' => $realization - $target,
            'remaining' => max($target - $realization, 0),
        ];
    }
}
