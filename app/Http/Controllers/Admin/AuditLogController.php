<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use App\Services\CsvExport;
use Illuminate\Http\Request;

/** Audit log viewer (NFR-05, FR-SET-01). Read-only. */
class AuditLogController extends Controller
{
    /** subject_type => route name of the document page, when the subject has one. */
    public const SUBJECT_ROUTES = [
        'StockAdjustment' => 'adjustments.show',
        'StockTake' => 'stock-takes.show',
        'StockTransfer' => 'transfers.show',
        'Purchase' => 'purchases.show',
        'PurchaseReturn' => 'purchase-returns.show',
        'Sale' => 'sales.show',
        'Refund' => 'refunds.show',
        'SupplierPayment' => 'supplier-payments.show',
        'Product' => 'products.show',
        'Supplier' => 'suppliers.show',
    ];

    public function index(Request $request)
    {
        if ($request->query('export') === 'csv') {
            return $this->export($request);
        }

        $logs = $this->filtered($request)->with(['user', 'store'])->paginate(50)->withQueryString();

        return view('admin.audit-log.index', [
            'logs' => $logs,
            'users' => User::orderBy('name')->pluck('name', 'id')->all(),
            'stores' => Store::orderBy('name')->pluck('name', 'id')->all(),
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action')->all(),
            'subjectTypes' => AuditLog::query()->whereNotNull('subject_type')->select('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')->all(),
            'subjectRoutes' => self::SUBJECT_ROUTES,
        ]);
    }

    /** Keys whose value differs between before and after, as [key => [before, after]]. */
    public static function diff(?array $before, ?array $after): array
    {
        $before ??= [];
        $after ??= [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        $diff = [];
        foreach ($keys as $key) {
            if (in_array($key, ['updated_at', 'created_at'], true)) {
                continue;
            }
            $b = $before[$key] ?? null;
            $a = $after[$key] ?? null;
            if (json_encode($b) !== json_encode($a)) {
                $diff[$key] = [$b, $a];
            }
        }

        return $diff;
    }

    public static function link(AuditLog $log): ?string
    {
        $route = $log->subject_type ? (self::SUBJECT_ROUTES[$log->subject_type] ?? null) : null;

        return $route && $log->subject_id ? route($route, $log->subject_id) : null;
    }

    private function export(Request $request)
    {
        $rows = (function () use ($request) {
            foreach ($this->filtered($request)->with(['user', 'store'])->limit(20000)->cursor() as $log) {
                $diff = self::diff($log->before, $log->after);
                $changes = implode('; ', array_map(fn ($k, $v) => $k.': '.self::scalar($v[0]).' -> '.self::scalar($v[1]), array_keys($diff), $diff));
                yield [
                    $log->created_at?->format('Y-m-d H:i:s'), $log->user?->name ?? __('System'), $log->action, $log->subject_type, $log->subject_id,
                    $log->subject_label, $log->store?->code, $log->ip, $changes,
                ];
            }
        })();

        return CsvExport::stream('audit-log', [__('Time'), __('User'), __('Action'), __('Subject type'), __('Subject ID'), __('Subject'), __('Store'), __('IP'), __('Changes')], $rows);
    }

    public static function scalar(mixed $v): string
    {
        if (is_null($v)) {
            return '—';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        return (string) $v;
    }

    private function filtered(Request $request)
    {
        return AuditLog::query()
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->user_id))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->action))
            ->when($request->filled('subject_type'), fn ($q) => $q->where('subject_type', $request->subject_type))
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->store_id))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->when($request->filled('q'), fn ($q) => $q->where('subject_label', 'like', '%'.$request->q.'%'))
            ->orderByDesc('id');
    }
}
