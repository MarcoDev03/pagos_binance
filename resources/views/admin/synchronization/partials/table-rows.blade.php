@forelse ($syncLogs as $log)
    <tr data-sync-log-id="{{ $log->id }}">
        <td class="font-mono-num small">#{{ $log->id }}</td>
        <td class="small">{{ $log->binanceConnection?->name }}</td>
        <td><span class="badge badge-soft-yellow text-uppercase">{{ $log->module }}</span></td>
        <td class="font-mono-num small text-secondary">{{ $log->started_at?->format('Y-m-d H:i:s') }}</td>
        <td class="font-mono-num small text-secondary">{{ $log->finished_at?->format('H:i:s') ?? '-' }}</td>
        <td class="text-end font-mono-num">{{ $log->records_found }}</td>
        <td class="text-end font-mono-num text-success">{{ $log->records_inserted }}</td>
        <td class="text-end font-mono-num text-info">{{ $log->records_updated }}</td>
        <td><x-admin.status-badge :status="$log->status" /></td>
        <td class="small text-danger text-break" style="max-width: 280px;">{{ $log->error_message ?: '-' }}</td>
    </tr>
@empty
    <x-admin.empty-state colspan="10" title="Sin sincronizaciones previas" message="Lanza una sincronización manual para consultar los movimientos recientes de Binance." />
@endforelse
