<?php

namespace App\Models;

use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title',
    'app',
    'type',
    'type_no',
    'created_date',
    'upload_date',
    'production_start_date',
    'talent_status',
    'talent_name',
    'production_status',
    'priority',
    'link',
    'notes',
    'sheet',
    'marketing_user_id',
    'pic_account_id',
    'pic_division_id',
    'script_ready_at',
    'talent_done_at',
    'production_done_at',
    'link_at',
    'published_url',
    'published_date',
    'published_by',
    'archived',
    'revision',
])]
class Content extends Model
{
    /** @use HasFactory<ContentFactory> */
    use HasFactory;

    public const SCRIPT_DUE_DAYS_BEFORE_START = 3;

    /**
     * Priorities exempt from per-stage H-3 script lateness (Trend, Urgent; rule D3).
     *
     * @var list<string>
     */
    public const SCRIPT_LATENESS_EXEMPT_PRIORITIES = ['priority:2', 'priority:3'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => 'priority:1',
        'archived' => false,
        'revision' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type_no' => 'integer',
            'created_date' => 'date:Y-m-d',
            'upload_date' => 'date:Y-m-d',
            'production_start_date' => 'date:Y-m-d',
            'sheet' => 'array',
            'script_ready_at' => 'datetime',
            'talent_done_at' => 'datetime',
            'production_done_at' => 'datetime',
            'link_at' => 'datetime',
            'published_date' => 'date:Y-m-d',
            'archived' => 'boolean',
            'revision' => 'integer',
        ];
    }

    // Option relation names carry the Option suffix so toArray() never overwrites the raw string FK columns.
    public function appOption(): BelongsTo
    {
        return $this->belongsTo(Option::class, 'app', 'id');
    }

    public function talentStatusOption(): BelongsTo
    {
        return $this->belongsTo(Option::class, 'talent_status', 'id');
    }

    public function talentNameOption(): BelongsTo
    {
        return $this->belongsTo(Option::class, 'talent_name', 'id');
    }

    public function productionStatusOption(): BelongsTo
    {
        return $this->belongsTo(Option::class, 'production_status', 'id');
    }

    public function marketingUser(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'marketing_user_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pic_account_id');
    }

    public function picDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'pic_division_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'published_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContentEvent::class, 'content_id')->orderByDesc('at')->orderByDesc('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('archived', false);
    }

    public function scopeArchived(Builder $query, bool $archived = true): void
    {
        $query->where('archived', $archived);
    }

    // Eager-loads Worksheet relations via separate IN queries so joins never duplicate content rows.
    public function scopeWithWorksheetRelations(Builder $query): void
    {
        $query->with([
            'appOption',
            'talentStatusOption',
            'talentNameOption',
            'productionStatusOption',
            'marketingUser',
            'pic',
            'picDivision',
            'publisher',
        ]);
    }

    public function scopeForWorksheet(Builder $query): void
    {
        $query->active()->withWorksheetRelations();
    }

    public function scriptDueDate(): ?string
    {
        if ($this->production_start_date === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $this->production_start_date->toDateString(),
            CreativeDeskDashboardFilter::TIMEZONE,
        )
            ->subDays(self::SCRIPT_DUE_DAYS_BEFORE_START)
            ->toDateString();
    }

    public function isScriptLate(?CarbonInterface $now = null): ?bool
    {
        $dueDate = $this->scriptDueDate();

        if ($dueDate === null) {
            return null;
        }

        if (in_array($this->priority, self::SCRIPT_LATENESS_EXEMPT_PRIORITIES, true)) {
            return false;
        }

        if ($this->script_ready_at !== null) {
            $readyDateWib = $this->script_ready_at
                ->copy()
                ->setTimezone(CreativeDeskDashboardFilter::TIMEZONE)
                ->toDateString();

            return $readyDateWib > $dueDate;
        }

        $todayWib = ($now ?? now())
            ->copy()
            ->setTimezone(CreativeDeskDashboardFilter::TIMEZONE)
            ->toDateString();

        return $todayWib > $dueDate;
    }
}
