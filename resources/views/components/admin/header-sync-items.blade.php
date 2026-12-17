@forelse ($notifications as $item)
    <div class="list-group-item bg-transparent border-secondary px-3 py-2">
        <div class="d-flex justify-content-between align-items-center">
            <span class="small fw-semibold text-white text-uppercase">{{ $item->module }}</span>
            <x-admin.status-badge :status="strtoupper($item->status)" />
        </div>
        <div class="small text-secondary mt-1">
            +{{ $item->records_inserted }} nuevos · {{ $item->records_updated }} act.
            <span class="float-end font-mono-num">{{ $item->started_at?->format('d/m H:i') }}</span>
        </div>
    </div>
@empty
    <div class="px-3 py-3 text-center text-secondary small">Sin sincronizaciones registradas aún.</div>
@endforelse
