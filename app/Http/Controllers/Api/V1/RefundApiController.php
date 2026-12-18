<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\Documents\CompleteRefund;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** REST API v1 - customer refunds posted by the POS (FR-RFD-01..04). */
class RefundApiController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'sale_id' => ['required_without:sale_number', 'nullable', 'integer'],
            'sale_number' => ['required_without:sale_id', 'nullable', 'string', 'max:40'],
            'reason_code' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sale_line_id' => ['nullable', 'integer'],
            'lines.*.sku' => ['nullable', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.restock' => ['nullable', 'boolean'],
        ]);

        $sale = ! empty($data['sale_id']) ? Sale::find($data['sale_id']) : Sale::where('number', $data['sale_number'])->first();
        if (! $sale) {
            throw ValidationException::withMessages(['sale_id' => __('Unknown sale.')]);
        }
        $sale->load(['store', 'lines.product', 'lines.variant']);
        abort_unless($user->canAccessStore($sale->store_id), 403, __('You do not have access to this store.'));
        abort_unless($user->hasPermission('returns.create'), 403, __('Your token does not carry the :permission permission.', ['permission' => 'returns.create']));

        $reason = null;
        if (! empty($data['reason_code'])) {
            $reason = ReturnReason::where('code', $data['reason_code'])->where('is_active', true)->first();
            if (! $reason) {
                throw ValidationException::withMessages(['reason_code' => __('Unknown or inactive return reason “:code”.', ['code' => $data['reason_code']])]);
            }
        }

        // Lines keyed by sale line id; a line may be addressed by its id or by the product / variant SKU.
        $lines = [];
        $refundTotal = 0.0;
        foreach ($data['lines'] as $input) {
            $saleLine = null;
            if (! empty($input['sale_line_id'])) {
                $saleLine = $sale->lines->firstWhere('id', (int) $input['sale_line_id']);
            } elseif (! empty($input['sku'])) {
                $sku = trim($input['sku']);
                $saleLine = $sale->lines->first(fn ($l) => ($l->variant?->sku ?? $l->product->sku) === $sku && $l->refundableQty() > 0)
                    ?? $sale->lines->first(fn ($l) => ($l->variant?->sku ?? $l->product->sku) === $sku);
            }
            if (! $saleLine) {
                throw ValidationException::withMessages(['lines' => __('A refund line does not match any line of sale :number.', ['number' => $sale->number])]);
            }
            $qty = (float) $input['qty'] + (float) ($lines[$saleLine->id]['qty'] ?? 0);
            $lines[$saleLine->id] = ['qty' => $qty, 'restock' => array_key_exists('restock', $input) ? (bool) $input['restock'] : ($reason ? $reason->restocks_by_default : true)];
            $unitNet = (float) $saleLine->unit_price * (1 - (float) $saleLine->discount_percent / 100);
            $refundTotal += (float) $input['qty'] * $unitNet * (1 + (float) $saleLine->tax_percent / 100);
        }

        // FR-RFD-04: above the store threshold the token needs returns.create_above_threshold.
        $threshold = (float) $sale->store->discount_threshold_percent;
        if ($threshold > 0 && $refundTotal > (float) $sale->total * $threshold / 100 && ! $user->hasPermission('returns.create_above_threshold')) {
            abort(403, __('This refund exceeds :percent% of the sale total and needs the :permission permission.', ['percent' => qty($threshold), 'permission' => 'returns.create_above_threshold']));
        }

        $refund = app(CompleteRefund::class)->handle($sale, $user, $lines, $reason?->id, $data['notes'] ?? null);

        return response()->json(['data' => self::transform($refund, $user->hasPermission('products.update_cost'))], 201);
    }

    public static function transform(Refund $refund, bool $canCost): array
    {
        $refund->loadMissing(['sale', 'store', 'reason', 'lines.product', 'lines.variant']);
        $movements = StockMovement::with(['product', 'variant', 'batch', 'user'])->where('reference_type', 'refund')->where('reference_id', $refund->id)->orderBy('id')->get();

        return [
            'id' => $refund->id,
            'number' => $refund->number,
            'sale' => ['id' => $refund->sale->id, 'number' => $refund->sale->number],
            'store' => ['id' => $refund->store->id, 'code' => $refund->store->code],
            'refunded_at' => $refund->refunded_at->toIso8601String(),
            'reason' => $refund->reason ? ['code' => $refund->reason->code, 'name' => $refund->reason->name] : null,
            'status' => $refund->status,
            'total' => (float) $refund->total,
            'notes' => $refund->notes,
            'lines' => $refund->lines->map(fn ($l) => [
                'id' => $l->id,
                'sale_line_id' => $l->sale_line_id,
                'product_id' => $l->product_id,
                'variant_id' => $l->variant_id,
                'sku' => $l->variant?->sku ?? $l->product->sku,
                'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''),
                'qty' => (float) $l->qty,
                'unit_price' => (float) $l->unit_price,
                'line_total' => (float) $l->line_total,
                'unit_cost' => $canCost ? (float) $l->unit_cost : null,
                'restock' => (bool) $l->restock,
            ])->values(),
            'movements' => $movements->map(fn ($m) => StockApiController::transformMovement($m, $canCost))->values(),
        ];
    }
}
