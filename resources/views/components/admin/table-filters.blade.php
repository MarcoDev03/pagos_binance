@props([
    'action',
    'filterOptions' => [],
    'showModule' => false,
    'showType' => false,
    'exportCsvUrl' => null,
    'exportExcelUrl' => null,
])

<div class="bn-card mb-4">
    <div class="bn-card-body">
        <form method="GET" action="{{ $action }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label">Buscar</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="ID, orden, moneda...">
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label">Desde</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label">Hasta</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label">Estado</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach (($filterOptions['statuses'] ?? []) as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-md-1">
                <label class="form-label">Activo</label>
                <select name="asset" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach (($filterOptions['assets'] ?? []) as $sym)
                        <option value="{{ $sym }}" {{ request('asset') === $sym ? 'selected' : '' }}>{{ $sym }}</option>
                    @endforeach
                </select>
            </div>

            @if ($showModule)
                <div class="col-6 col-md-2">
                    <label class="form-label">Módulo</label>
                    <select name="module" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (($filterOptions['modules'] ?? []) as $k => $lbl)
                            <option value="{{ $k }}" {{ request('module') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($showType)
                <div class="col-6 col-md-2">
                    <label class="form-label">Tipo movimiento</label>
                    <select name="transaction_type" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (($filterOptions['types'] ?? []) as $tp)
                            <option value="{{ $tp }}" {{ request('transaction_type') === $tp ? 'selected' : '' }}>{{ $tp }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{ $extra ?? '' }}

            <div class="col-6 col-md-2">
                <label class="form-label">Ordenar por</label>
                <div class="input-group input-group-sm">
                    <select name="sort" class="form-select form-select-sm">
                        <option value="transaction_date" {{ request('sort', 'transaction_date') === 'transaction_date' ? 'selected' : '' }}>Fecha</option>
                        <option value="amount" {{ request('sort') === 'amount' ? 'selected' : '' }}>Importe</option>
                        <option value="status" {{ request('sort') === 'status' ? 'selected' : '' }}>Estado</option>
                    </select>
                    <select name="dir" class="form-select form-select-sm" style="max-width: 78px;">
                        <option value="desc" {{ request('dir', 'desc') === 'desc' ? 'selected' : '' }}>DESC</option>
                        <option value="asc" {{ request('dir') === 'asc' ? 'selected' : '' }}>ASC</option>
                    </select>
                </div>
            </div>

            <div class="col-12 col-md-auto d-flex flex-wrap gap-2 ms-auto">
                <button type="submit" class="btn btn-binance btn-sm">
                    <i class="bi bi-funnel me-1"></i> Filtrar
                </button>
                <a href="{{ $action }}" class="btn btn-dark-outline btn-sm">Limpiar</a>

                @if ($exportCsvUrl)
                    <a href="{{ $exportCsvUrl . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-filetype-csv me-1"></i> CSV
                    </a>
                @endif
                @if ($exportExcelUrl)
                    <a href="{{ $exportExcelUrl . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                @endif
            </div>
        </form>
    </div>
</div>
