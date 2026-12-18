<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    public const STATUSES = [
        'requested' => 'Requested',
        'draft' => 'Draft',
        'in_transit' => 'In transit',
        'received' => 'Received',
        'cancelled' => 'Cancelled',
    ];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected $casts = [
        'transfer_date' => 'date',
        'expected_arrival_date' => 'date',
        'dispatched_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function fromStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }

    public function toStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['requested', 'draft'], true);
    }

    /** Requests may be changed by whoever can raise them; an approved draft needs products.transfer_stock (FR-TRF-09). */
    public function isEditableBy(User $user): bool
    {
        return $this->status === 'requested' || ($this->status === 'draft' && $user->can('products.transfer_stock'));
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** STATUSES with translated labels, for select options and filters. */
    public static function statusLabels(): array
    {
        return array_map(fn ($label) => __($label), self::STATUSES);
    }
}
