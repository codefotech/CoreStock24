<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Audit;
use App\Services\DocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * M14 - Records a supplier payment and allocates it to purchases (FR-PAY-01..05).
 *
 * $allocations: [purchase_id => amount]. When $autoFifo is true the amount is spread oldest-due-first.
 */
class RecordSupplierPayment
{
    public function handle(Supplier $supplier, User $user, array $data, array $allocations = [], bool $autoFifo = false): SupplierPayment
    {
        $amount = round((float) $data['amount'], 4);
        if ($amount <= 0) {
            throw new StockException(__('Amount must be greater than zero.'));
        }

        return DB::transaction(function () use ($supplier, $user, $data, $allocations, $autoFifo, $amount) {
            $open = Purchase::query()->where('supplier_id', $supplier->id)
                ->whereIn('status', ['received', 'partially_received', 'partially_paid'])
                ->where('balance', '>', 0)
                ->orderBy('due_date')->orderBy('purchase_date')
                ->lockForUpdate()->get();

            if ($autoFifo) {
                $allocations = [];
                $left = $amount;
                foreach ($open as $purchase) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, (float) $purchase->balance);
                    $allocations[$purchase->id] = $take;
                    $left = round($left - $take, 4);
                }
            }

            $allocated = 0.0;
            foreach ($allocations as $purchaseId => $alloc) {
                $alloc = round((float) $alloc, 4);
                if ($alloc <= 0) {
                    continue;
                }
                $purchase = $open->firstWhere('id', (int) $purchaseId);
                if (! $purchase) {
                    throw new StockException(__('One of the selected purchases is not open for this supplier.'));
                }
                if ($alloc > (float) $purchase->balance + 0.0001) {
                    throw new StockException(__('Allocation to :number exceeds its balance.', ['number' => $purchase->number]));
                }
                $allocated += $alloc;
            }
            if ($allocated > $amount + 0.0001) {
                throw new StockException(__('Allocations exceed the payment amount.'));
            }

            $payment = SupplierPayment::create([
                'number' => DocumentNumber::next('supplier_payment'),
                'supplier_id' => $supplier->id,
                'store_id' => $data['store_id'],
                'payment_date' => $data['payment_date'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?: null,
                'amount' => $amount,
                'unallocated' => round($amount - $allocated, 4),   // FR-PAY-02 supplier credit
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            foreach ($allocations as $purchaseId => $alloc) {
                $alloc = round((float) $alloc, 4);
                if ($alloc <= 0) {
                    continue;
                }
                $purchase = $open->firstWhere('id', (int) $purchaseId);
                $payment->allocations()->create(['purchase_id' => $purchase->id, 'amount' => $alloc]);
                $purchase->paid = round((float) $purchase->paid + $alloc, 4);
                $purchase->refreshBalance();
                $purchase->save();
            }

            Audit::log('created', $payment, $payment->number, null, ['amount' => $amount, 'allocated' => $allocated]);

            return $payment;
        });
    }

    /** FR-PAY-05 - Void a payment and reverse its allocations. */
    public function void(SupplierPayment $payment, User $user, ?string $reason = null): void
    {
        if ($payment->isVoided()) {
            throw new StockException(__('This payment is already voided.'));
        }
        DB::transaction(function () use ($payment, $user, $reason) {
            foreach ($payment->allocations as $allocation) {
                $purchase = Purchase::query()->whereKey($allocation->purchase_id)->lockForUpdate()->first();
                $purchase->paid = round((float) $purchase->paid - (float) $allocation->amount, 4);
                $purchase->refreshBalance();
                $purchase->save();
            }
            $payment->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason, 'unallocated' => 0]);
            Audit::log('voided', $payment, $payment->number, null, ['reason' => $reason]);
        });
    }
}
