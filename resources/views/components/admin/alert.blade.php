@if (session('success'))
    <div class="alert border-0 d-flex align-items-center justify-content-between mb-4" style="background: rgba(14,203,129,0.14); color: #0ecb81;" role="alert">
        <div><i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}</div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if (session('info'))
    <div class="alert border-0 d-flex align-items-center justify-content-between mb-4" style="background: rgba(59,130,246,0.14); color: #60a5fa;" role="alert">
        <div><i class="bi bi-info-circle-fill me-2"></i>{{ session('info') }}</div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert border-0 d-flex align-items-center justify-content-between mb-4" style="background: rgba(246,70,93,0.14); color: #f6465d;" role="alert">
        <div><i class="bi bi-exclamation-octagon-fill me-2"></i>{{ session('error') }}</div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert border-0 mb-4" style="background: rgba(246,70,93,0.14); color: #f6465d;" role="alert">
        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Revisa los siguientes errores:</div>
        <ul class="mb-0 small ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
