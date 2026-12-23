<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Task category master. code is the fixed identity of a category; the name may be renamed.
 */
#[Fillable(['code', 'name', 'description', 'is_active', 'deleted_by'])]
class TaskCategory extends Model
{
    use SoftDeletes;

    /**
     * The "Lainnya" category: only an Admin maintains it, and its tasks describe the work in their own words.
     */
    public const CODE_OTHER = 'lainnya';

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (TaskCategory $category) {
            $category->code ??= Str::limit(Str::slug($category->name), 100, '').'-'.Str::lower(Str::random(6));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'category_id');
    }

    /**
     * Categories a task may newly be put in, with "Lainnya" last.
     */
    public function scopeSelectable(Builder $query): void
    {
        $query->where('is_active', true)
            ->orderByRaw('case when code = ? then 1 else 0 end', [self::CODE_OTHER])
            ->orderBy('name');
    }

    public function isOther(): bool
    {
        return $this->code === self::CODE_OTHER;
    }

    /**
     * Whether any task, deleted ones included, has ever been saved with this category and still has it.
     */
    public function isUsed(): bool
    {
        return (bool) ($this->tasks_exists ?? $this->tasks()->withTrashed()->exists());
    }
}
