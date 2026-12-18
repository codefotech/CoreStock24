<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $guarded = [];

    protected $casts = ['is_system' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function taxRule(): BelongsTo
    {
        return $this->belongsTo(TaxRule::class);
    }

    /** "Parent > Child" label for pickers. */
    public function getPathAttribute(): string
    {
        return $this->parent ? $this->parent->path.' > '.$this->name : $this->name;
    }

    /** Flat list of all categories ordered as a tree, with depth, for select boxes. */
    public static function tree(?int $parentId = null, int $depth = 0): array
    {
        $rows = [];
        $items = static::query()->where('parent_id', $parentId)->orderBy('sort_order')->orderBy('name')->get();
        foreach ($items as $item) {
            $item->depth = $depth;
            $rows[] = $item;
            $rows = array_merge($rows, static::tree($item->id, $depth + 1));
        }

        return $rows;
    }
}
