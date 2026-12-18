<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'partially_received' => 'Partially received',
        'received' => 'Received',
        'partially_paid' => 'Partially paid',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected $casts = [
        'purchase_date' => 'date',
        'due_date' => 'date',
        'received_at' => 'datetime',
        'apply_markup_on_receive' => 'boolean',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'submitted'], true);
    }

    /** Goods have been (at least partly) received, so a payable exists. */
    public function isReceived(): bool
    {
        return in_array($this->status, ['partially_received', 'received', 'partially_paid', 'paid'], true);
    }

    public function canReceive(): bool
    {
        return in_array($this->status, ['draft', 'submitted', 'partially_received'], true);
    }

    public function isOverdue(): bool
    {
        return $this->due_date && $this->due_date->isPast() && (float) $this->balance > 0 && $this->isReceived();
    }

    /** Recompute totals from lines (server-side, FR-PUR header totals). Amounts in document currency, total in base. */
    public function recalculateTotals(): void
    {
        $subtotal = $discount = $tax = 0.0;
        foreach ($this->lines as $line) {
            $gross = (float) $line->qty * (float) $line->unit_cost;
            $lineDiscount = $gross * (float) $line->discount_percent / 100;
            $net = $gross - $lineDiscount;
            $lineTax = $net * (float) $line->tax_percent / 100;
            $subtotal += $gross;
            $discount += $lineDiscount;
            $tax += $lineTax;
        }
        $rate = (float) ($this->exchange_rate_to_base ?: 1);
        $this->subtotal = round($subtotal, 4);
        $this->discount = round($discount, 4);
        $this->tax = round($tax, 4);
        $this->total = round(($subtotal - $discount + $tax) * $rate, 4);
        $this->refreshBalance();
    }

    /** balance = total - paid - returned; status follows the balance once received (BR-DOC-06). */
    public function refreshBalance(): void
    {
        $this->balance = round((float) $this->total - (float) $this->paid - (float) $this->returned, 4);
        if ($this->isReceived() && $this->status !== 'partially_received') {
            if ($this->balance <= 0.0001) {
                $this->status = 'paid';
            } elseif ((float) $this->paid > 0 || (float) $this->returned > 0) {
                $this->status = 'partially_paid';
            } else {
                $this->status = 'received';
            }
        }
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
