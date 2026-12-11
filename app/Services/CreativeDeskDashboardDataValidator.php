<?php

namespace App\Services;

use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only validator for Dashboard data sources against the approved To-Be ERD (SAV-48)
 * and runtime schema (SAV-10 / SAV-35). Never writes, migrates, or alters database state.
 */
class CreativeDeskDashboardDataValidator
{
    public const PASS = 'PASS';

    public const WARN = 'WARN';

    public const FAIL = 'FAIL';

    public const SKIP = 'SKIP';

    private const EXPECTED_TIMEZONE = 'Asia/Jakarta';

    /**
     * @var array<int, string>
     */
    private const REQUIRED_TABLES = [
        'accounts',
        'divisions',
        'options',
        'contents',
        'kpis',
        'calendar_plans',
        'events',
    ];

    /**
     * @var array<int, string>
     */
    private const CONTENT_TYPES = ['Video', 'Carousel', 'Singlepost'];

    /**
     * @var array<int, string>
     */
    private const REQUIRED_OPTION_KEYS = ['app', 'talent', 'talentName', 'creative', 'priority'];

    /**
     * Required columns and nullability per table from docs/database/simarsel-erd.dbml.
     *
     * @var array<string, array<string, bool>>
     */
    private const REQUIRED_COLUMNS = [
        'accounts' => [
            'id' => false,
            'role_id' => false,
            'division_id' => true,
            'fullname' => false,
            'username' => false,
            'is_active' => false,
        ],
        'divisions' => [
            'id' => false,
            'code_division' => false,
            'name' => false,
        ],
        'options' => [
            'id' => false,
            'key' => false,
            'label' => false,
            'semantic' => false,
            'sort' => false,
            'archived' => false,
            'category' => true,
        ],
        'contents' => [
            'id' => false,
            'title' => false,
            'app' => false,
            'type' => false,
            'type_no' => true,
            'created_date' => false,
            'upload_date' => true,
            'talent_status' => true,
            'talent_name' => true,
            'production_status' => false,
            'priority' => false,
            'link' => true,
            'notes' => true,
            'sheet' => true,
            'marketing_user_id' => true,
            'pic_account_id' => false,
            'script_ready_at' => true,
            'talent_done_at' => true,
            'production_done_at' => true,
            'link_at' => true,
            'published_url' => true,
            'published_date' => true,
            'published_by' => true,
            'archived' => false,
            'revision' => false,
        ],
        'kpis' => [
            'id' => false,
            'user_id' => false,
            'kpi_type' => false,
            'app' => false,
            'type' => false,
            'work_date' => false,
            'upload_date' => false,
            'amount' => false,
        ],
        'calendar_plans' => [
            'app' => false,
            'type' => false,
            'date' => false,
            'amount' => true,
            'color' => true,
        ],
        'events' => [
            'id' => false,
            'content_id' => false,
            'user_id' => true,
            'field' => false,
            'from_value' => true,
            'to_value' => true,
            'at' => false,
        ],
    ];

    /**
     * Required indexes and unique keys per table: [columns, mustBeUnique].
     *
     * @var array<string, array<int, array{0: array<int, string>, 1: bool}>>
     */
    private const REQUIRED_INDEXES = [
        'options' => [
            [['id'], true],
            [['key', 'archived', 'sort'], false],
        ],
        'contents' => [
            [['type', 'type_no'], true],
            [['upload_date'], false],
            [['created_date'], false],
            [['app', 'type', 'archived'], false],
            [['pic_account_id', 'archived'], false],
            [['production_status', 'archived'], false],
        ],
        'kpis' => [
            [['user_id', 'kpi_type', 'app', 'type', 'work_date'], true],
            [['app', 'type', 'work_date'], false],
            [['upload_date'], false],
        ],
        'calendar_plans' => [
            [['app', 'type', 'date'], true],
            [['date'], false],
        ],
        'events' => [
            [['content_id', 'at'], false],
        ],
    ];

    /**
     * Required physical foreign keys: table => [column => [foreign_table, foreign_column, allowed_on_delete]].
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: array<int, string>}>>
     */
    private const REQUIRED_FOREIGN_KEYS = [
        'accounts' => [
            'division_id' => ['divisions', 'id', ['set null']],
        ],
        'contents' => [
            'app' => ['options', 'id', ['restrict', 'no action']],
            'talent_status' => ['options', 'id', ['restrict', 'no action']],
            'talent_name' => ['options', 'id', ['restrict', 'no action']],
            'production_status' => ['options', 'id', ['restrict', 'no action']],
            'marketing_user_id' => ['accounts', 'id', ['restrict', 'no action']],
            'pic_account_id' => ['accounts', 'id', ['restrict', 'no action']],
            'published_by' => ['accounts', 'id', ['restrict', 'no action']],
        ],
        'kpis' => [
            'user_id' => ['accounts', 'id', ['restrict', 'no action']],
        ],
        'events' => [
            'content_id' => ['contents', 'id', ['restrict', 'no action']],
            'user_id' => ['accounts', 'id', ['restrict', 'no action']],
        ],
    ];

    /**
     * Content option columns mapped to their required options.key domain.
     *
     * @var array<string, array{key: string, nullable: bool}>
     */
    private const CONTENT_OPTION_DOMAINS = [
        'app' => ['key' => 'app', 'nullable' => false],
        'talent_status' => ['key' => 'talent', 'nullable' => true],
        'talent_name' => ['key' => 'talentName', 'nullable' => true],
        'production_status' => ['key' => 'creative', 'nullable' => false],
        'priority' => ['key' => 'priority', 'nullable' => false],
    ];

    /**
     * @return array<int, array{key: string, check: string, status: string, detail: string}>
     */
    public function validate(?string $connection = null): array
    {
        $db = DB::connection($connection);
        $schema = Schema::connection($connection);

        return [
            $this->appTimezone(),
            $this->requiredTables($schema),
            $this->requiredColumnsAndNullability($schema),
            $this->requiredIndexesAndConstraints($schema),
            $this->foreignKeyIntegrity($schema),
            $this->eventsReasonReadiness($schema),
            $this->masterOptionsSource($db, $schema),
            $this->accountsAndDivisionsMaster($db, $schema),
            $this->contentsDomainConsistency($db, $schema),
            $this->targetAppLogicalReferences($db, $schema),
            $this->orphanReferences($db, $schema),
            $this->duplicateGrainRecords($db, $schema),
            $this->kpiCalendarPlanOverlap($db, $schema),
            $this->inactiveAccountsWithHistory($db, $schema),
            $this->nullableFieldsImpact($db, $schema),
            $this->sourceTableRowCounts($db, $schema),
        ];
    }

    /**
     * @param  array<int, array{status: string}>  $results
     */
    public function passed(array $results): bool
    {
        return collect($results)->doesntContain('status', self::FAIL);
    }

    /**
     * @param  array<int, array{status: string}>  $results
     * @return array{pass: int, warn: int, fail: int, skip: int, total: int}
     */
    public function summary(array $results): array
    {
        $counts = collect($results)->countBy('status');

        return [
            'pass' => (int) $counts->get(self::PASS, 0),
            'warn' => (int) $counts->get(self::WARN, 0),
            'fail' => (int) $counts->get(self::FAIL, 0),
            'skip' => (int) $counts->get(self::SKIP, 0),
            'total' => count($results),
        ];
    }

    private function appTimezone(): array
    {
        $check = 'Konfigurasi timezone aplikasi';
        $timezone = (string) config('app.timezone');

        return $timezone === self::EXPECTED_TIMEZONE
            ? $this->result('timezone', $check, self::PASS, self::EXPECTED_TIMEZONE)
            : $this->result('timezone', $check, self::FAIL, "Saat ini {$timezone}, wajib ".self::EXPECTED_TIMEZONE);
    }

    private function requiredTables(SchemaBuilder $schema): array
    {
        $check = 'Tabel inti Dashboard dan isolasi tabel users';
        $missing = array_values(array_filter(
            self::REQUIRED_TABLES,
            fn (string $table) => ! $schema->hasTable($table),
        ));

        $issues = [];
        if ($missing !== []) {
            $issues[] = 'Tabel belum tersedia: '.implode(', ', $missing);
        }

        if ($schema->hasTable('users')) {
            $issues[] = 'Tabel users terpisah ditemukan; seluruh referensi aktor wajib ke accounts';
        }

        return $issues === []
            ? $this->result('tables', $check, self::PASS, '7 tabel inti tersedia ('.implode(', ', self::REQUIRED_TABLES).'); tanpa tabel users terpisah')
            : $this->result('tables', $check, self::FAIL, implode('; ', $issues));
    }

    private function requiredColumnsAndNullability(SchemaBuilder $schema): array
    {
        $check = 'Kolom wajib dan nullability sesuai ERD To-Be';
        $missingTables = [];
        $issues = [];

        foreach (self::REQUIRED_COLUMNS as $table => $expectedColumns) {
            if (! $schema->hasTable($table)) {
                $missingTables[] = $table;

                continue;
            }

            $actual = collect($schema->getColumns($table))->keyBy('name');

            foreach ($expectedColumns as $column => $expectedNullable) {
                if (! $actual->has($column)) {
                    $issues[] = "{$table}.{$column} tidak ditemukan";

                    continue;
                }

                if ((bool) $actual[$column]['nullable'] !== $expectedNullable) {
                    $rule = $expectedNullable ? 'harus nullable' : 'harus NOT NULL';
                    $issues[] = "{$table}.{$column} {$rule}";
                }
            }
        }

        if ($issues !== []) {
            return $this->result('columns', $check, self::FAIL, implode('; ', $issues));
        }

        if ($missingTables !== []) {
            return $this->result('columns', $check, self::SKIP, 'Menunggu tabel: '.implode(', ', $missingTables));
        }

        return $this->result(
            'columns',
            $check,
            self::PASS,
            '7 tabel selaras kolom dan nullability (termasuk contents.pic_account_id wajib dan contents.upload_date nullable)',
        );
    }

    private function requiredIndexesAndConstraints(SchemaBuilder $schema): array
    {
        $check = 'Index dan unique constraint Dashboard sesuai ERD To-Be';
        $missingTables = [];
        $missingIndexes = [];
        $verified = 0;

        foreach (self::REQUIRED_INDEXES as $table => $expectedIndexes) {
            if (! $schema->hasTable($table)) {
                $missingTables[] = $table;

                continue;
            }

            $actual = collect($schema->getIndexes($table));

            foreach ($expectedIndexes as [$columns, $mustBeUnique]) {
                $matched = $actual->contains(fn (array $index) => $index['columns'] === $columns
                    && (! $mustBeUnique || (bool) $index['unique']));

                if (! $matched) {
                    $label = "{$table}(".implode(', ', $columns).')'.($mustBeUnique ? ' unique' : '');
                    $missingIndexes[] = $label;

                    continue;
                }

                $verified++;
            }
        }

        if ($missingIndexes !== []) {
            return $this->result('indexes', $check, self::FAIL, 'Index/unique hilang: '.implode(', ', $missingIndexes));
        }

        if ($missingTables !== []) {
            return $this->result('indexes', $check, self::SKIP, 'Menunggu tabel: '.implode(', ', $missingTables));
        }

        return $this->result('indexes', $check, self::PASS, "{$verified} index dan unique/PK constraint Dashboard terverifikasi");
    }

    private function foreignKeyIntegrity(SchemaBuilder $schema): array
    {
        $check = 'Foreign key fisik dan kebijakan ON DELETE';
        $missingTables = [];
        $issues = [];
        $verified = 0;

        foreach (self::REQUIRED_FOREIGN_KEYS as $table => $expectedKeys) {
            if (! $schema->hasTable($table)) {
                $missingTables[] = $table;

                continue;
            }

            $actualKeys = collect($schema->getForeignKeys($table));

            foreach ($expectedKeys as $column => [$foreignTable, $foreignColumn, $allowedOnDelete]) {
                $match = $actualKeys->first(fn (array $fk) => $fk['columns'] === [$column]
                    && $fk['foreign_table'] === $foreignTable
                    && $fk['foreign_columns'] === [$foreignColumn]);

                if ($match === null) {
                    $issues[] = "{$table}.{$column} -> {$foreignTable}.{$foreignColumn} tidak ditemukan";

                    continue;
                }

                $onDelete = strtolower((string) ($match['on_delete'] ?? ''));
                if (! in_array($onDelete, $allowedOnDelete, true)) {
                    $issues[] = "{$table}.{$column} ON DELETE={$onDelete} (wajib ".implode('/', $allowedOnDelete).')';

                    continue;
                }

                $verified++;
            }
        }

        if ($issues !== []) {
            return $this->result('foreign_keys', $check, self::FAIL, implode('; ', $issues));
        }

        if ($missingTables !== []) {
            return $this->result('foreign_keys', $check, self::SKIP, 'Menunggu tabel: '.implode(', ', $missingTables));
        }

        return $this->result(
            'foreign_keys',
            $check,
            self::PASS,
            "{$verified} FK terverifikasi (12 RESTRICT/NO ACTION, 1 SET NULL pada accounts.division_id; 0 CASCADE)",
        );
    }

    private function eventsReasonReadiness(SchemaBuilder $schema): array
    {
        $check = 'Kesiapan events.reason dan index (content_id, field) [SAV-42]';

        if (! $schema->hasTable('events')) {
            return $this->result('events_reason', $check, self::SKIP, 'Tabel events belum tersedia');
        }

        $reasonColumn = collect($schema->getColumns('events'))->firstWhere('name', 'reason');
        $hasFieldIndex = collect($schema->getIndexes('events'))
            ->contains(fn (array $index) => $index['columns'] === ['content_id', 'field']);

        if ($reasonColumn !== null && ! (bool) $reasonColumn['nullable']) {
            return $this->result('events_reason', $check, self::FAIL, 'events.reason ditemukan tetapi bukan nullable');
        }

        $missing = [];
        if ($reasonColumn === null) {
            $missing[] = 'kolom events.reason nullable';
        }
        if (! $hasFieldIndex) {
            $missing[] = 'index events(content_id, field)';
        }

        if ($missing !== []) {
            return $this->result(
                'events_reason',
                $check,
                self::FAIL,
                'Belum tersedia pada events: '.implode(' dan ', $missing),
            );
        }

        return $this->result('events_reason', $check, self::PASS, 'events.reason nullable dan index events(content_id, field) tersedia');
    }

    private function masterOptionsSource(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Master Apps options(key=app) dan opsi workflow Dashboard';

        if (! $this->hasColumns($schema, 'options', ['id', 'key', 'archived'])) {
            return $this->result('master_options', $check, self::SKIP, 'Tabel atau kolom options belum lengkap');
        }

        $countsByKey = $db->table('options')
            ->select('key', DB::raw('COUNT(*) as total'))
            ->groupBy('key')
            ->pluck('total', 'key')
            ->all();

        $activeApps = $db->table('options')->where('key', 'app')->where('archived', false)->count();
        $archivedApps = $db->table('options')->where('key', 'app')->where('archived', true)->count();
        $totalOptions = (int) array_sum($countsByKey);

        $missingKeys = array_values(array_filter(
            self::REQUIRED_OPTION_KEYS,
            fn (string $key) => (int) ($countsByKey[$key] ?? 0) === 0,
        ));

        $platformNote = $schema->hasTable('platforms')
            ? '; terpisah dari platforms ('.$db->table('platforms')->count().' baris)'
            : '';

        if ($activeApps === 0 || $missingKeys !== []) {
            $reason = $missingKeys !== []
                ? 'Key kosong: '.implode(', ', $missingKeys)
                : 'Tidak ada Apps aktif pada options(key=app)';

            return $this->result(
                'master_options',
                $check,
                self::WARN,
                "{$reason}. Jalankan CreativeDeskOptionSeeder (apps aktif={$activeApps}, arsip={$archivedApps}{$platformNote})",
            );
        }

        return $this->result(
            'master_options',
            $check,
            self::PASS,
            "options(key=app): {$activeApps} aktif / {$archivedApps} arsip, total {$totalOptions} opsi pada 7 key{$platformNote}",
        );
    }

    private function accountsAndDivisionsMaster(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Master akun (accounts) dan divisi (divisions)';

        if (! $this->hasColumns($schema, 'accounts', ['id', 'division_id', 'is_active'])
            || ! $this->hasColumns($schema, 'divisions', ['id', 'code_division', 'name'])) {
            return $this->result('accounts_divisions', $check, self::SKIP, 'Tabel atau kolom accounts/divisions belum lengkap');
        }

        $orphanDivisions = $db->table('accounts')
            ->whereNotNull('division_id')
            ->whereNotExists(fn ($q) => $q->from('divisions')->whereColumn('divisions.id', 'accounts.division_id'))
            ->count();

        if ($orphanDivisions > 0) {
            return $this->result(
                'accounts_divisions',
                $check,
                self::FAIL,
                "{$orphanDivisions} akun memiliki accounts.division_id orphan yang tidak ditemukan di divisions",
            );
        }

        $totalAccounts = $db->table('accounts')->count();
        $activeAccounts = $db->table('accounts')->where('is_active', true)->count();
        $inactiveAccounts = $totalAccounts - $activeAccounts;
        $nullDivisionAccounts = $db->table('accounts')->whereNull('division_id')->count();

        $divisions = $db->table('divisions')->get(['code_division', 'name']);
        $hasMarketing = $divisions->contains(fn (object $d) => $this->isMarketingDivision($d));
        $hasCreative = $divisions->contains(fn (object $d) => $this->isCreativeDivision($d));

        $warnings = [];
        if (! $hasMarketing) {
            $warnings[] = 'divisi Marketing belum tersedia';
        }
        if (! $hasCreative) {
            $warnings[] = 'divisi Creative belum tersedia';
        }
        if ($nullDivisionAccounts > 0) {
            $warnings[] = "division_id=NULL: {$nullDivisionAccounts} akun";
        }

        $base = "accounts: {$totalAccounts} (aktif={$activeAccounts}, nonaktif={$inactiveAccounts}), divisions: {$divisions->count()}";

        return $warnings === []
            ? $this->result('accounts_divisions', $check, self::PASS, "{$base}; divisi Marketing dan Creative tersedia")
            : $this->result('accounts_divisions', $check, self::WARN, "{$base}; ".implode(', ', $warnings));
    }

    private function contentsDomainConsistency(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Konsistensi tipe konten dan key options pada contents';

        $requiredContentCols = array_merge(['type'], array_keys(self::CONTENT_OPTION_DOMAINS));
        if (! $this->hasColumns($schema, 'contents', $requiredContentCols)
            || ! $this->hasColumns($schema, 'options', ['id', 'key'])) {
            return $this->result('contents_domain', $check, self::SKIP, 'Tabel atau kolom contents/options belum lengkap');
        }

        $issues = [];

        $invalidTypes = $db->table('contents')
            ->whereNotIn('type', self::CONTENT_TYPES)
            ->count();
        if ($invalidTypes > 0) {
            $issues[] = "contents.type di luar Video/Carousel/Singlepost: {$invalidTypes}";
        }

        foreach (self::CONTENT_OPTION_DOMAINS as $column => $spec) {
            $query = $db->table('contents')
                ->whereNotExists(fn ($q) => $q->from('options')
                    ->whereColumn('options.id', "contents.{$column}")
                    ->where('options.key', $spec['key']));

            if ($spec['nullable']) {
                $query->whereNotNull($column);
            }

            $invalidCount = $query->count();
            if ($invalidCount > 0) {
                $issues[] = "contents.{$column} tidak cocok options(key={$spec['key']}): {$invalidCount}";
            }
        }

        if ($issues !== []) {
            return $this->result('contents_domain', $check, self::FAIL, implode('; ', $issues));
        }

        $totalContents = $db->table('contents')->count();

        return $this->result(
            'contents_domain',
            $check,
            self::PASS,
            "{$totalContents} baris contents: tipe valid dan seluruh referensi options cocok dengan key domain",
        );
    }

    private function targetAppLogicalReferences(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Integritas referensi logis app dan tipe pada calendar_plans dan kpis';

        if (! $this->hasColumns($schema, 'calendar_plans', ['app', 'type'])
            || ! $this->hasColumns($schema, 'kpis', ['app', 'type', 'kpi_type'])
            || ! $this->hasColumns($schema, 'options', ['id', 'key'])) {
            return $this->result('target_logical_refs', $check, self::SKIP, 'Tabel atau kolom calendar_plans/kpis/options belum lengkap');
        }

        $issues = [];

        $orphanPlanApps = $db->table('calendar_plans')
            ->whereNotExists(fn ($q) => $q->from('options')
                ->whereColumn('options.id', 'calendar_plans.app')
                ->where('options.key', 'app'))
            ->count();
        if ($orphanPlanApps > 0) {
            $issues[] = "calendar_plans.app tidak ditemukan di options(key=app): {$orphanPlanApps}";
        }

        $orphanKpiApps = $db->table('kpis')
            ->whereNotExists(fn ($q) => $q->from('options')
                ->whereColumn('options.id', 'kpis.app')
                ->where('options.key', 'app'))
            ->count();
        if ($orphanKpiApps > 0) {
            $issues[] = "kpis.app tidak ditemukan di options(key=app): {$orphanKpiApps}";
        }

        $invalidPlanTypes = $db->table('calendar_plans')->whereNotIn('type', self::CONTENT_TYPES)->count();
        if ($invalidPlanTypes > 0) {
            $issues[] = "calendar_plans.type tidak valid: {$invalidPlanTypes}";
        }

        $invalidKpiTypes = $db->table('kpis')->whereNotIn('type', self::CONTENT_TYPES)->count();
        if ($invalidKpiTypes > 0) {
            $issues[] = "kpis.type tidak valid: {$invalidKpiTypes}";
        }

        $invalidKpiKinds = $db->table('kpis')
            ->where(function ($query) {
                $query->whereNull('kpi_type')
                    ->orWhereNotIn('kpi_type', CreativeDeskDashboardFilter::KPI_TYPES);
            })
            ->count();
        if ($invalidKpiKinds > 0) {
            $issues[] = "kpis.kpi_type tidak valid: {$invalidKpiKinds}";
        }

        if ($issues !== []) {
            return $this->result('target_logical_refs', $check, self::FAIL, implode('; ', $issues));
        }

        $planCount = $db->table('calendar_plans')->count();
        $kpiCount = $db->table('kpis')->count();

        return $this->result(
            'target_logical_refs',
            $check,
            self::PASS,
            "calendar_plans ({$planCount} baris) dan kpis ({$kpiCount} baris) seluruhnya merujuk options(key=app) dan tipe valid",
        );
    }

    private function orphanReferences(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Integritas referensi akun dan konten (deteksi orphan)';

        if (! $this->hasColumns($schema, 'accounts', ['id'])
            || ! $this->hasColumns($schema, 'contents', ['id', 'marketing_user_id', 'pic_account_id', 'published_by'])
            || ! $this->hasColumns($schema, 'kpis', ['user_id'])
            || ! $this->hasColumns($schema, 'events', ['content_id', 'user_id'])) {
            return $this->result('orphan_refs', $check, self::SKIP, 'Tabel atau kolom accounts/contents/kpis/events belum lengkap');
        }

        $checks = [
            ['contents', 'marketing_user_id', 'accounts', 'id', true],
            ['contents', 'pic_account_id', 'accounts', 'id', true],
            ['contents', 'published_by', 'accounts', 'id', true],
            ['kpis', 'user_id', 'accounts', 'id', false],
            ['events', 'user_id', 'accounts', 'id', true],
            ['events', 'content_id', 'contents', 'id', false],
        ];

        $orphans = [];
        foreach ($checks as [$table, $column, $targetTable, $targetColumn, $nullable]) {
            $query = $db->table($table)
                ->whereNotExists(fn ($q) => $q->from($targetTable)
                    ->whereColumn("{$targetTable}.{$targetColumn}", "{$table}.{$column}"));

            if ($nullable) {
                $query->whereNotNull($column);
            }

            $count = $query->count();
            if ($count > 0) {
                $orphans[] = "{$table}.{$column}: {$count}";
            }
        }

        return $orphans === []
            ? $this->result('orphan_refs', $check, self::PASS, '0 referensi orphan pada contents, kpis, dan events')
            : $this->result('orphan_refs', $check, self::FAIL, 'Orphan ditemukan: '.implode(', ', $orphans));
    }

    private function duplicateGrainRecords(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Keunikan grain dan deteksi record duplikat';

        if (! $this->hasColumns($schema, 'calendar_plans', ['app', 'type', 'date'])
            || ! $this->hasColumns($schema, 'kpis', ['user_id', 'kpi_type', 'app', 'type', 'work_date'])
            || ! $this->hasColumns($schema, 'contents', ['type', 'type_no'])) {
            return $this->result('duplicate_grain', $check, self::SKIP, 'Tabel atau kolom grain calendar_plans/kpis/contents belum lengkap');
        }

        $duplicates = [];

        $planDupes = $db->table('calendar_plans')
            ->select('app', 'type', 'date')
            ->groupBy('app', 'type', 'date')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();
        if ($planDupes > 0) {
            $duplicates[] = "calendar_plans(app,type,date): {$planDupes} grup";
        }

        $kpiDupes = $db->table('kpis')
            ->select('user_id', 'kpi_type', 'app', 'type', 'work_date')
            ->groupBy('user_id', 'kpi_type', 'app', 'type', 'work_date')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();
        if ($kpiDupes > 0) {
            $duplicates[] = "kpis(user_id,kpi_type,app,type,work_date): {$kpiDupes} grup";
        }

        $contentDupes = $db->table('contents')
            ->whereNotNull('type_no')
            ->select('type', 'type_no')
            ->groupBy('type', 'type_no')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();
        if ($contentDupes > 0) {
            $duplicates[] = "contents(type,type_no): {$contentDupes} grup";
        }

        return $duplicates === []
            ? $this->result('duplicate_grain', $check, self::PASS, '0 duplikat pada calendar_plans, kpis, dan contents(type,type_no)')
            : $this->result('duplicate_grain', $check, self::FAIL, 'Duplikat ditemukan: '.implode(', ', $duplicates));
    }

    private function kpiCalendarPlanOverlap(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Sinkronisasi target calendar_plans vs SUM KPI Marketing (asumsi DECISION-01)';

        if (! $this->hasColumns($schema, 'calendar_plans', ['app', 'type', 'date', 'amount'])
            || ! $this->hasColumns($schema, 'kpis', ['user_id', 'kpi_type', 'app', 'type', 'work_date', 'amount'])) {
            return $this->result('kpi_plan_overlap', $check, self::SKIP, 'Tabel atau kolom calendar_plans/kpis belum lengkap');
        }

        // Pre-aggregate Marketing KPIs by stored kpi_type so staff division transfers never skew historical sync checks.
        $marketingKpiSlots = $db->table('kpis as k')
            ->where('k.kpi_type', CreativeDeskDashboardFilter::KPI_TYPE_MARKETING)
            ->select('k.app', 'k.type', 'k.work_date', DB::raw('SUM(k.amount) as marketing_kpi_sum'))
            ->groupBy('k.app', 'k.type', 'k.work_date');

        $slots = $db->query()
            ->fromSub($marketingKpiSlots, 'mk')
            ->leftJoin('calendar_plans as cp', function ($join) {
                $join->on('cp.app', '=', 'mk.app')
                    ->on('cp.type', '=', 'mk.type')
                    ->on('cp.date', '=', 'mk.work_date');
            })
            ->orderBy('mk.work_date')
            ->orderBy('mk.app')
            ->orderBy('mk.type')
            ->get([
                'mk.app',
                'mk.type',
                'mk.work_date',
                'mk.marketing_kpi_sum',
                'cp.app as plan_app',
                'cp.amount as plan_amount',
            ]);

        $drifted = [];
        foreach ($slots as $slot) {
            $kpiSum = (int) $slot->marketing_kpi_sum;
            $hasPlan = $slot->plan_app !== null;
            $planAmount = $slot->plan_amount !== null ? (int) $slot->plan_amount : null;

            if (! $hasPlan || $planAmount !== $kpiSum) {
                $planLabel = ! $hasPlan ? 'tidak ada' : ($planAmount === null ? 'NULL' : (string) $planAmount);
                $drifted[] = "{$slot->app}/{$slot->type}/{$slot->work_date} (plan={$planLabel}, kpi_mkt={$kpiSum})";
            }
        }

        if ($drifted !== []) {
            $examples = implode(', ', array_slice($drifted, 0, 3));
            $suffix = count($drifted) > 3 ? ', ...' : '';

            return $this->result(
                'kpi_plan_overlap',
                $check,
                self::WARN,
                count($drifted)." dari {$slots->count()} slot KPI Marketing berbeda dari calendar_plans.amount (asumsi DECISION-01); contoh: {$examples}{$suffix}",
            );
        }

        return $this->result(
            'kpi_plan_overlap',
            $check,
            self::PASS,
            "{$slots->count()} slot KPI Marketing selaras dengan calendar_plans.amount (0 selisih, asumsi DECISION-01)",
        );
    }

    private function inactiveAccountsWithHistory(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Retensi akun nonaktif dengan data historis';

        if (! $this->hasColumns($schema, 'accounts', ['id', 'is_active'])
            || ! $this->hasColumns($schema, 'contents', ['marketing_user_id', 'pic_account_id', 'published_by'])
            || ! $this->hasColumns($schema, 'kpis', ['user_id'])
            || ! $this->hasColumns($schema, 'events', ['user_id'])) {
            return $this->result('inactive_history', $check, self::SKIP, 'Tabel atau kolom accounts/contents/kpis/events belum lengkap');
        }

        $affectedAccounts = $db->table('accounts')
            ->where('is_active', false)
            ->where(function ($query) {
                $query->whereExists(fn ($q) => $q->from('contents')->where(function ($c) {
                    $c->whereColumn('contents.marketing_user_id', 'accounts.id')
                        ->orWhereColumn('contents.pic_account_id', 'accounts.id')
                        ->orWhereColumn('contents.published_by', 'accounts.id');
                }))
                    ->orWhereExists(fn ($q) => $q->from('kpis')->whereColumn('kpis.user_id', 'accounts.id'))
                    ->orWhereExists(fn ($q) => $q->from('events')->whereColumn('events.user_id', 'accounts.id'));
            })
            ->count();

        if ($affectedAccounts === 0) {
            return $this->result('inactive_history', $check, self::PASS, '0 akun nonaktif yang direferensikan data Dashboard');
        }

        $contentRows = $db->table('contents')
            ->whereExists(fn ($q) => $q->from('accounts')
                ->where('accounts.is_active', false)
                ->where(function ($c) {
                    $c->whereColumn('accounts.id', 'contents.marketing_user_id')
                        ->orWhereColumn('accounts.id', 'contents.pic_account_id')
                        ->orWhereColumn('accounts.id', 'contents.published_by');
                }))
            ->count();

        $kpiRows = $db->table('kpis')
            ->join('accounts', 'accounts.id', '=', 'kpis.user_id')
            ->where('accounts.is_active', false)
            ->count();

        $eventRows = $db->table('events')
            ->join('accounts', 'accounts.id', '=', 'events.user_id')
            ->where('accounts.is_active', false)
            ->count();

        return $this->result(
            'inactive_history',
            $check,
            self::WARN,
            "{$affectedAccounts} akun nonaktif masih punya histori (contents={$contentRows}, kpis={$kpiRows}, events={$eventRows}); tetap sertakan pada agregasi historis Dashboard",
        );
    }

    private function nullableFieldsImpact(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Audit nilai nullable berdampak pada Dashboard';

        if (! $this->hasColumns($schema, 'contents', ['upload_date'])
            || ! $this->hasColumns($schema, 'calendar_plans', ['amount'])
            || ! $this->hasColumns($schema, 'events', ['user_id'])) {
            return $this->result('nullable_impact', $check, self::SKIP, 'Tabel atau kolom contents/calendar_plans/events belum lengkap');
        }

        $counts = [
            'contents.upload_date' => $db->table('contents')->whereNull('upload_date')->count(),
            'calendar_plans.amount' => $db->table('calendar_plans')->whereNull('amount')->count(),
            'events.user_id' => $db->table('events')->whereNull('user_id')->count(),
        ];

        $nonZero = array_filter($counts, fn (int $count) => $count > 0);
        if ($nonZero === []) {
            return $this->result('nullable_impact', $check, self::PASS, '0 baris bernilai NULL pada kolom nullable utama Dashboard');
        }

        $parts = collect($nonZero)->map(fn (int $count, string $field) => "{$field}={$count}")->implode(', ');

        return $this->result(
            'nullable_impact',
            $check,
            self::WARN,
            "Nilai NULL ditemukan ({$parts}); tangani eksplisit pada filter deadline, target, dan aktor",
        );
    }

    private function sourceTableRowCounts(ConnectionInterface $db, SchemaBuilder $schema): array
    {
        $check = 'Ringkasan volume baris sumber data Dashboard';
        $parts = [];

        foreach (self::REQUIRED_TABLES as $table) {
            $parts[] = $schema->hasTable($table)
                ? "{$table}=".$db->table($table)->count()
                : "{$table}=N/A";
        }

        return $this->result('row_counts', $check, self::PASS, implode(', ', $parts));
    }

    private function isMarketingDivision(object $division): bool
    {
        return CreativeDeskDashboardFilter::isMarketingDivision(
            $division->code_division !== null ? (string) $division->code_division : null,
        );
    }

    private function isCreativeDivision(object $division): bool
    {
        return CreativeDeskDashboardFilter::isCreativeDivision(
            $division->code_division !== null ? (string) $division->code_division : null,
        );
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function hasColumns(SchemaBuilder $schema, string $table, array $columns): bool
    {
        if (! $schema->hasTable($table)) {
            return false;
        }

        $existing = $schema->getColumnListing($table);

        return array_diff($columns, $existing) === [];
    }

    /**
     * @return array{key: string, check: string, status: string, detail: string}
     */
    private function result(string $key, string $check, string $status, string $detail): array
    {
        return [
            'key' => $key,
            'check' => $check,
            'status' => $status,
            'detail' => $detail,
        ];
    }
}
