<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardProductionQueueService
{
    private const EXCLUDED_GROUP = '__excluded__';

    /**
     * Status Produksi semantics per queue group; shared with the Worksheet queue_group filter.
     *
     * @var array<string, list<string>>
     */
    public const GROUP_SEMANTICS = [
        'script' => ['Script'],
        'editing' => ['Execution', 'Editing'],
        'qc' => ['QC'],
        'revision' => ['Revision'],
        'upload' => ['Ready'],
    ];

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Group active non-Posted contents into Script, Editing, QC, Revision, and Ready without double-counting.
     * Contents in Posted status are excluded regardless of published_date.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $semantics = $this->repository->workflowOptionSemantics();

        $query = $this->repository->applyNotPostedStatus(
            $this->repository->contentsQuery($filter, dateColumn: null),
        );

        // Group by production_status in SQL so unique content IDs are counted once without joining options/events.
        $buckets = $this->repository
            ->applyUploadDatePeriodWithCreatedFallback($query, $filter)
            ->select(['contents.production_status'])
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.production_status')
            ->get();

        $counts = [
            'script' => 0,
            'editing' => 0,
            'qc' => 0,
            'revision' => 0,
            'upload' => 0,
        ];
        $unmappedCount = 0;

        foreach ($buckets as $bucket) {
            $rowTotal = (int) $bucket->total;
            $creativeSemantic = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_STATUS][(string) $bucket->production_status] ?? null;

            $groupKey = $this->classify($creativeSemantic);

            if ($groupKey === self::EXCLUDED_GROUP) {
                continue;
            }

            if ($groupKey === null) {
                $unmappedCount += $rowTotal;

                continue;
            }

            $counts[$groupKey] += $rowTotal;
        }

        $mappedTotal = array_sum($counts);

        return [
            'filter' => $filter->toArray(),
            'date_basis' => 'upload_date',
            'date_basis_fallback' => 'created_date',
            'total' => $mappedTotal + $unmappedCount,
            'mapped_total' => $mappedTotal,
            'unmapped_count' => $unmappedCount,
            'groups' => [
                [
                    'key' => 'script',
                    'label' => 'Script',
                    'count' => $counts['script'],
                    'criteria' => [
                        'creative_semantic' => self::GROUP_SEMANTICS['script'],
                    ],
                ],
                [
                    'key' => 'editing',
                    'label' => 'Editing',
                    'count' => $counts['editing'],
                    'criteria' => [
                        'creative_semantic' => self::GROUP_SEMANTICS['editing'],
                    ],
                ],
                [
                    'key' => 'qc',
                    'label' => 'QC',
                    'count' => $counts['qc'],
                    'criteria' => [
                        'creative_semantic' => self::GROUP_SEMANTICS['qc'],
                    ],
                ],
                [
                    'key' => 'revision',
                    'label' => 'Revision',
                    'count' => $counts['revision'],
                    'criteria' => [
                        'creative_semantic' => self::GROUP_SEMANTICS['revision'],
                    ],
                ],
                [
                    'key' => 'upload',
                    'label' => 'Ready',
                    'count' => $counts['upload'],
                    'criteria' => [
                        'creative_semantic' => self::GROUP_SEMANTICS['upload'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Mutually exclusive stage mapping by production_status semantic; Posted is excluded, unknown returns null (unmapped).
     */
    private function classify(?string $creativeSemantic): ?string
    {
        if ($creativeSemantic === 'Posted') {
            return self::EXCLUDED_GROUP;
        }

        foreach (self::GROUP_SEMANTICS as $group => $semantics) {
            if (in_array($creativeSemantic, $semantics, true)) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Status Produksi option IDs that belong to a queue group, resolved by semantic (no hardcoded IDs).
     *
     * @return list<string>
     */
    public function statusOptionIdsForGroup(string $group): array
    {
        $semantics = $this->repository->workflowOptionSemantics()[CreativeDeskDashboardFilter::OPTION_KEY_STATUS];

        return array_keys(array_filter(
            $semantics,
            fn (string $semantic) => in_array($semantic, self::GROUP_SEMANTICS[$group], true),
        ));
    }
}
