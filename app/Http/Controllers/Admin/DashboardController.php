<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\PaymentSetting;
use App\Models\SyncLog;
use App\Services\Admin\DashboardAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.dashboard.index', $this->buildDashboardData($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDashboardData(Request $request): array
    {
        $dateFrom = $request->input('date_from', now()->subDays(29)->toDateString());
        $dateTo = $request->input('date_to', now()->toDateString());

        $from = Carbon::parse($dateFrom)->startOfDay();
        $to = Carbon::parse($dateTo)->endOfDay();

        $user = $request->user();
        $activeConnection = BinanceConnection::resolveForUser($user, false);
        $connectionIds = BinanceConnection::ownedIdsFor($user);

        $summary = $this->analytics->buildCommercialSummary($from, $to, $connectionIds);

        $paymentSetting = PaymentSetting::forUser($user);

        $lastSync = SyncLog::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->whereIn('module', ['pay', 'binance_internal'])
            ->latest('id')
            ->first();

        return [
            'summary' => $summary,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'activeConnection' => $activeConnection,
            'paymentSetting' => $paymentSetting,
            'lastSync' => $lastSync,
        ];
    }
}
