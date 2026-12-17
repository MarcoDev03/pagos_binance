<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Admin\ExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminSalesController extends Controller
{
    public function __construct(
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.sales.index', $this->buildSalesIndexData($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSalesIndexData(Request $request): array
    {
        $baseQuery = $this->filteredSalesQuery($request);

        $sales = (clone $baseQuery)
            ->with(['user', 'items', 'payTransaction.payOrder'])
            ->latest('verified_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $totalRevenue = (string) ((clone $baseQuery)->sum('total_usdt') ?? '0');
        $totalCount = (clone $baseQuery)->count();
        $completedCount = Order::query()->visibleToAdmin($request->user())->where('status', Order::STATUS_COMPLETADO)->count();
        $verifiedCount = Order::query()->visibleToAdmin($request->user())->where('status', Order::STATUS_VERIFICADO)->count();
        $averageTicket = $totalCount > 0 ? bcdiv($totalRevenue, (string) $totalCount, 4) : '0';

        return [
            'sales' => $sales,
            'kpis' => [
                'total_revenue' => $totalRevenue,
                'total_count' => $totalCount,
                'completed_count' => $completedCount,
                'verified_count' => $verifiedCount,
                'average_ticket' => $averageTicket,
            ],
        ];
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $orders = $this->filteredSalesQuery($request)
            ->with(['user', 'items', 'payTransaction.payOrder'])
            ->latest('verified_at')
            ->latest('id')
            ->limit(5000)
            ->get();

        $rows = $orders->map(function (Order $order): array {
            $productsSummary = $order->items
                ->map(fn ($item) => "{$item->quantity}x {$item->product_name}")
                ->implode(' | ');

            return [
                $order->order_number,
                $order->user?->name ?? 'N/D',
                $order->user?->email ?? '',
                $productsSummary,
                rtrim(rtrim((string) $order->total_usdt, '0'), '.') ?: '0',
                $order->currency ?: 'USDT',
                $order->status,
                $order->paymentStatusLabel(),
                $order->submitted_transaction_code ?? '',
                $order->payTransaction?->external_id ?? '',
                $order->paid_at?->format('Y-m-d H:i:s') ?? '',
                $order->verified_at?->format('Y-m-d H:i:s') ?? '',
            ];
        });

        return $this->exportService->streamCsv(
            'ventas-confirmadas-'.now()->format('Ymd-His').'.csv',
            ['N° Pedido', 'Cliente', 'Email', 'Productos', 'Total', 'Moneda', 'Estado Pedido', 'Estado Pago', 'Código Cliente', 'Referencia Binance', 'Fecha Pago', 'Fecha Verificación'],
            $rows
        );
    }

    private function filteredSalesQuery(Request $request): Builder
    {
        $statusFilter = $request->input('status');
        $allowedStatuses = [Order::STATUS_VERIFICADO, Order::STATUS_COMPLETADO];

        return Order::query()
            ->visibleToAdmin($request->user())
            ->when(
                in_array($statusFilter, $allowedStatuses, true),
                fn (Builder $q) => $q->where('status', $statusFilter),
                fn (Builder $q) => $q->whereIn('status', $allowedStatuses)
            )
            ->when($request->input('search'), function (Builder $q, string $term) {
                $q->where(fn (Builder $sub) => $sub
                    ->where('order_number', 'like', "%{$term}%")
                    ->orWhere('submitted_transaction_code', 'like', "%{$term}%")
                    ->orWhereHas('user', fn (Builder $uq) => $uq
                        ->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                    )
                );
            })
            ->when($request->input('date_from'), fn (Builder $q, string $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($request->input('date_to'), fn (Builder $q, string $to) => $q->where('created_at', '<=', $to.' 23:59:59'));
    }
}
