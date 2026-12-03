<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RunSyncRequest;
use App\Jobs\SyncBinanceModuleJob;
use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Binance\BinanceSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SynchronizationController extends Controller
{
    public function __construct(
        private readonly BinanceSyncService $syncService,
    ) {}

    public function index(Request $request): View
    {
        $connections = BinanceConnection::query()->orderBy('id')->get();
        $syncLogs = SyncLog::query()
            ->with('binanceConnection')
            ->when($request->input('module'), fn ($q, $m) => $q->where('module', $m))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('started_at')
            ->paginate(20)
            ->withQueryString();

        $pendingJobsCount = DB::table('jobs')->count();
        $autoSyncEnabled = Setting::getValue('auto_sync_enabled', '1') === '1';

        return view('admin.synchronization.index', [
            'connections' => $connections,
            'syncLogs' => $syncLogs,
            'pendingJobsCount' => $pendingJobsCount,
            'autoSyncEnabled' => $autoSyncEnabled,
        ]);
    }

    public function run(RunSyncRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $connection = BinanceConnection::query()->findOrFail($validated['connection_id']);

        if (! $connection->enabled) {
            return redirect()
                ->route('admin.synchronization.index')
                ->with('error', 'La conexión seleccionada está deshabilitada. Habilítala en Configuración API primero.');
        }

        $startIso = ! empty($validated['date_from'])
            ? Carbon::parse($validated['date_from'])->startOfDay()->toIso8601String()
            : null;
        $endIso = ! empty($validated['date_to'])
            ? Carbon::parse($validated['date_to'])->endOfDay()->toIso8601String()
            : null;

        $mode = $validated['execution_mode'] ?? 'queue';
        $modules = $validated['modules'];

        if ($mode === 'sync') {
            $start = $startIso ? Carbon::parse($startIso) : null;
            $end = $endIso ? Carbon::parse($endIso) : null;
            $results = [];

            foreach ($modules as $module) {
                $log = $this->syncService->syncModule($connection, $module, $start, $end);
                $results[] = strtoupper($module).': '.$log->status." ({$log->records_inserted} nuevos, {$log->records_updated} act.)";
            }

            SystemLog::record(
                'manual_sync_immediate',
                'sync',
                'Sincronización inmediata ejecutada para módulos: '.implode(', ', $modules),
                $request
            );

            return redirect()
                ->route('admin.synchronization.index')
                ->with('success', 'Sincronización finalizada -> '.implode(' | ', $results));
        }

        foreach ($modules as $module) {
            SyncBinanceModuleJob::dispatch($connection->id, $module, $startIso, $endIso);
        }

        SystemLog::record(
            'manual_sync_queued',
            'sync',
            'Sincronización encolada para módulos: '.implode(', ', $modules),
            $request
        );

        return redirect()
            ->route('admin.synchronization.index')
            ->with('success', 'Sincronización encolada en segundo plano para: '.implode(', ', array_map('strtoupper', $modules)).'. El progreso se actualizará en el historial.');
    }

    public function status(): JsonResponse
    {
        $latest = SyncLog::query()
            ->with('binanceConnection:id,name')
            ->latest('started_at')
            ->limit(10)
            ->get()
            ->map(fn (SyncLog $log) => [
                'id' => $log->id,
                'connection' => $log->binanceConnection?->name,
                'module' => strtoupper($log->module),
                'status' => $log->status,
                'found' => $log->records_found,
                'inserted' => $log->records_inserted,
                'updated' => $log->records_updated,
                'skipped' => $log->records_skipped,
                'started_at' => $log->started_at?->format('Y-m-d H:i:s'),
                'finished_at' => $log->finished_at?->format('Y-m-d H:i:s'),
                'error_message' => $log->error_message,
            ]);

        return response()->json([
            'pending_jobs' => DB::table('jobs')->count(),
            'running_count' => SyncLog::query()->where('status', SyncLog::STATUS_RUNNING)->count(),
            'logs' => $latest,
        ]);
    }
}
