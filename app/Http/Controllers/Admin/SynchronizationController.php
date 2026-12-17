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
        return view('admin.synchronization.index', $this->buildSyncIndexData($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSyncIndexData(Request $request): array
    {
        $user = $request->user();
        BinanceConnection::resolveForUser($user, true);
        $connectionIds = BinanceConnection::ownedIdsFor($user);

        $connections = BinanceConnection::query()
            ->visibleTo($user)
            ->orderBy('id')
            ->get();
        $syncLogs = SyncLog::query()
            ->with('binanceConnection')
            ->whereIn('binance_connection_id', $connectionIds)
            ->when($request->input('module'), fn ($q, $m) => $q->where('module', $m))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $pendingJobsCount = DB::table('jobs')->count();
        $autoSyncEnabled = Setting::getValue('auto_sync_enabled', '1') === '1';

        return [
            'connections' => $connections,
            'syncLogs' => $syncLogs,
            'pendingJobsCount' => $pendingJobsCount,
            'autoSyncEnabled' => $autoSyncEnabled,
        ];
    }

    public function run(RunSyncRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $connection = BinanceConnection::query()->findOrFail($validated['connection_id']);

        if (! $connection->isOwnedBy($request->user())) {
            abort(403, 'No tienes autorización para ejecutar sincronizaciones sobre la conexión Binance de otro administrador.');
        }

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

        $mode = $validated['execution_mode'] ?? 'sync';
        $modules = $validated['modules'];

        if ($mode === 'sync') {
            $start = $startIso ? Carbon::parse($startIso) : null;
            $end = $endIso ? Carbon::parse($endIso) : null;
            $results = [];
            $errors = [];

            foreach ($modules as $module) {
                $log = $this->syncService->syncModule($connection, $module, $start, $end);
                $results[] = strtoupper($module).': '.$log->status." ({$log->records_found} enc., {$log->records_inserted} nuevos, {$log->records_updated} act.)";
                if ($log->status !== SyncLog::STATUS_SUCCESS) {
                    $errors[] = strtoupper($module).': '.($log->error_message ?: 'Error desconocido');
                }
            }

            SystemLog::record(
                'manual_sync_immediate',
                'sync',
                'Sincronización inmediata ejecutada para módulos: '.implode(', ', $modules),
                $request
            );

            if (! empty($errors)) {
                return redirect()
                    ->route('admin.synchronization.index')
                    ->with('error', 'Error en sincronización -> '.implode(' | ', $errors));
            }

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

    public function status(Request $request): JsonResponse
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());

        $latest = SyncLog::query()
            ->with('binanceConnection:id,name')
            ->whereIn('binance_connection_id', $connectionIds)
            ->latest('id')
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
            'running_count' => SyncLog::query()
                ->whereIn('binance_connection_id', $connectionIds)
                ->where('status', SyncLog::STATUS_RUNNING)
                ->count(),
            'logs' => $latest,
        ]);
    }
}
