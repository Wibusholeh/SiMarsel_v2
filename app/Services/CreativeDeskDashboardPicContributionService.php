<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardPicContributionService
{
    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Two separate metrics per PIC Produksi and credited division (contents.pic_division_id):
     * - assigned_count: unique contents assigned to the PIC by events.field = pic_account_id with events.at in the period.
     * - completed_count: unique contents in Posted status with upload_date in the period, credited to contents.pic_account_id.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        // [account_id][division_id] => ['assigned_count' => int, 'completed_count' => int]
        $matrix = [];

        $assignments = $this->repository->picAssignmentEventsQuery($filter)
            ->selectRaw('events.to_value as account_id, contents.pic_division_id as division_id, COUNT(DISTINCT events.content_id) as total')
            ->groupBy('events.to_value', 'contents.pic_division_id')
            ->get();

        $invalidEvents = 0;
        foreach ($assignments as $row) {
            $accountId = trim((string) $row->account_id);

            if (preg_match('/^[1-9]\d*$/', $accountId) !== 1) {
                $invalidEvents += (int) $row->total;

                continue;
            }

            $matrix[(int) $accountId][(int) $row->division_id]['assigned_count'] = (int) $row->total;
        }

        $postedIds = $this->repository->postedStatusOptionIds();
        if ($postedIds !== []) {
            $completed = $this->repository
                ->contentsForKpiQuery($filter, dateColumn: 'upload_date', staffColumn: 'pic_account_id')
                ->whereIn('contents.production_status', $postedIds)
                ->selectRaw('contents.pic_account_id as account_id, contents.pic_division_id as division_id, COUNT(*) as total')
                ->groupBy('contents.pic_account_id', 'contents.pic_division_id')
                ->get();

            foreach ($completed as $row) {
                $matrix[(int) $row->account_id][(int) $row->division_id]['completed_count'] = (int) $row->total;
            }
        }

        $accounts = $this->repository->accountsByIds(array_keys($matrix));
        $divisions = $this->repository->divisions()->keyBy('id');

        $items = [];
        foreach ($accounts as $account) {
            ksort($matrix[(int) $account->id]);
            foreach ($matrix[(int) $account->id] as $divisionId => $counts) {
                $division = $divisions->get($divisionId);
                $items[] = [
                    'account_id' => (int) $account->id,
                    'fullname' => (string) $account->fullname,
                    'username' => (string) $account->username,
                    'is_active' => (bool) $account->is_active,
                    'division' => [
                        'id' => $divisionId,
                        'code_division' => (string) $division->code_division,
                        'name' => (string) $division->name,
                    ],
                    'assigned_count' => $counts['assigned_count'] ?? 0,
                    'completed_count' => $counts['completed_count'] ?? 0,
                ];
            }

            unset($matrix[(int) $account->id]);
        }

        // Events whose to_value points to a missing account are reported, never credited.
        foreach ($matrix as $byDivision) {
            $invalidEvents += array_sum(array_column($byDivision, 'assigned_count'));
        }

        return [
            'filter' => $filter->toArray(),
            'is_empty' => $items === [],
            'summary' => [
                'assigned_total' => array_sum(array_column($items, 'assigned_count')),
                'completed_total' => array_sum(array_column($items, 'completed_count')),
            ],
            'items' => $items,
            'data_limitations' => [
                'contents_without_assignment_history_count' => $this->repository->countContentsWithoutPicAssignmentHistory($filter),
                'invalid_assignment_event_count' => $invalidEvents,
            ],
        ];
    }
}
