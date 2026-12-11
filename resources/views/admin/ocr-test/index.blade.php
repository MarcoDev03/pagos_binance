@extends('layouts.admin')

@section('title', 'Prueba de reconocimiento OCR')
@section('page-title', 'Prueba de reconocimiento OCR')
@section('page-subtitle', 'Herramienta independiente con Tesseract OCR para validar capturas de transferencias Binance sin modificar pagos ni Binance API')

@section('page-actions')
    <span class="badge {{ $diagnostics['available'] ? 'badge-soft-green' : 'badge-soft-red' }}">
        <i class="bi {{ $diagnostics['available'] ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' }} me-1"></i>
        {{ $diagnostics['available'] ? 'Tesseract OCR activo' : 'Tesseract no disponible' }}
    </span>
@endsection

@push('styles')
<style>
    .ocr-dropzone {
        border: 1.5px dashed var(--border-subtle);
        border-radius: 12px;
        background: #12161c;
        padding: 1.25rem;
        transition: border-color 0.16s ease, background-color 0.16s ease;
    }

    .ocr-dropzone.has-file {
        border-color: rgba(252, 213, 53, 0.55);
    }

    .ocr-preview-frame {
        background: #0b0e11;
        border: 1px solid var(--border-subtle);
        border-radius: 10px;
        min-height: 220px;
        max-height: 360px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        padding: 0.75rem;
    }

    .ocr-preview-frame img {
        max-width: 100%;
        max-height: 330px;
        width: auto;
        height: auto;
        object-fit: contain;
        border-radius: 6px;
    }

    .ocr-raw-box {
        background: #0b0e11;
        border: 1px solid var(--border-subtle);
        border-radius: 10px;
        padding: 1rem;
        max-height: 280px;
        overflow-y: auto;
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.8rem;
        color: #cfd5df;
        white-space: pre-wrap;
        word-break: break-word;
    }
</style>
@endpush

@section('content')
    @if (! $diagnostics['available'])
        <div class="alert alert-danger border-0 mb-4" style="background: rgba(246,70,93,0.14); color: #f6465d;">
            <i class="bi bi-exclamation-octagon-fill me-2"></i>
            <strong>Tesseract OCR no está listo:</strong> {{ $diagnostics['message'] }}
        </div>
    @endif

    <div id="ocrErrorAlert" class="alert alert-danger border-0 d-none mb-4" style="background: rgba(246,70,93,0.14); color: #f6465d;"></div>

    <div class="row g-4">
        {{-- Columna izquierda: 1. IDs, 2. Carga y vista previa, 3. Botón Verificar imagen --}}
        <div class="col-12 col-xl-6">
            <div class="bn-card h-100">
                <div class="bn-card-header">
                    <div>
                        <h2 class="bn-card-title">
                            <i class="bi bi-upc-scan text-warning me-2"></i>Configuración de prueba OCR
                        </h2>
                        <small class="text-secondary">{{ $diagnostics['message'] }}</small>
                    </div>
                </div>

                <div class="bn-card-body">
                    <form id="ocrTestForm" enctype="multipart/form-data" novalidate>
                        @csrf

                        {{-- 1. Campos de identificación (texto exacto sin alterar dígitos largos) --}}
                        <div class="row g-3 mb-4">
                            <div class="col-12 col-md-6">
                                <label for="expected_id_1" class="form-label">ID esperado</label>
                                <input
                                    type="text"
                                    id="expected_id_1"
                                    name="expected_id_1"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="100"
                                    class="form-control font-mono-num"
                                    placeholder="Ingresa el ID de orden esperado"
                                >
                                <div class="form-text text-secondary">Se compara como cadena exacta contra el ID de orden extraído.</div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="expected_id_2" class="form-label">Segundo ID de prueba</label>
                                <input
                                    type="text"
                                    id="expected_id_2"
                                    name="expected_id_2"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="100"
                                    class="form-control font-mono-num"
                                    placeholder="Ingresa otro ID de prueba"
                                >
                                <div class="form-text text-secondary">Permite probar simultáneamente un ID distinto o incorrecto.</div>
                            </div>
                        </div>

                        {{-- 2. Carga y vista previa de imagen --}}
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label for="receipt_image" class="form-label mb-0">Captura de comprobante Binance (JPG, JPEG, PNG)</label>
                                <span id="ocrFileNameBadge" class="badge badge-soft-muted d-none font-mono-num"></span>
                            </div>

                            <div id="ocrDropzone" class="ocr-dropzone">
                                <input
                                    type="file"
                                    id="receipt_image"
                                    name="receipt_image"
                                    accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                                    class="d-none"
                                >

                                <div id="ocrPreviewFrame" class="ocr-preview-frame mb-3">
                                    <div id="ocrPreviewPlaceholder" class="text-center text-secondary">
                                        <i class="bi bi-image fs-1 d-block mb-2 opacity-75"></i>
                                        <div class="small fw-semibold text-white">Ninguna captura seleccionada</div>
                                        <div class="small">Admite archivos JPG, JPEG y PNG</div>
                                    </div>
                                    <img id="ocrPreviewImg" src="" alt="Vista previa del comprobante" class="d-none">
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="small text-secondary" id="ocrSelectedFileText">Selecciona una captura de pantalla para iniciar.</div>
                                    <button type="button" id="btnPickImage" class="btn btn-dark-outline btn-sm">
                                        <i class="bi bi-upload me-1"></i> <span id="btnPickImageLabel">Seleccionar imagen</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- 3. Botón de análisis --}}
                        <div class="d-grid">
                            <button type="submit" id="btnVerifyOcr" class="btn btn-binance py-2" @if (! $diagnostics['available']) disabled @endif>
                                <span id="btnVerifyDefault">
                                    <i class="bi bi-cpu me-1"></i> Verificar imagen
                                </span>
                                <span id="btnVerifyLoading" class="d-none">
                                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                                    Analizando captura con Tesseract OCR...
                                </span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Columna derecha: 4. Resultados de comparación y 5. Imagen analizada con botón "Ver" --}}
        <div class="col-12 col-xl-6">
            <div id="ocrEmptyStateCard" class="bn-card h-100 d-flex align-items-center justify-content-center p-5 text-center">
                <div>
                    <i class="bi bi-file-earmark-text fs-1 text-warning d-block mb-3 opacity-75"></i>
                    <h2 class="h6 fw-bold text-white mb-2">Esperando análisis de captura</h2>
                    <p class="small text-secondary mb-0" style="max-width: 380px;">
                        Introduce los identificadores de prueba, selecciona la captura del comprobante de Binance y pulsa <strong>Verificar imagen</strong> para ver los resultados aquí mismo sin recargar la página.
                    </p>
                </div>
            </div>

            <div id="ocrResultsWrapper" class="d-none d-grid gap-4">
                {{-- 4. Resultados de comparación --}}
                <div class="bn-card">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title">
                            <i class="bi bi-check2-square text-warning me-2"></i>Resultados de comparación
                        </h2>
                        <span id="ocrAnalyzedAtBadge" class="badge badge-soft-muted font-mono-num"></span>
                    </div>
                    <div class="bn-card-body">
                        <div class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                            <div class="small text-secondary mb-1">ID de orden extraído del comprobante</div>
                            <div id="resExtractedOrderId" class="h6 font-mono-num text-warning fw-bold mb-0 text-break"></div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <div class="p-3 rounded border border-secondary h-100" style="background: #12161c;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                        <span class="small fw-semibold text-white">ID esperado</span>
                                        <span id="comp1Badge" class="badge"></span>
                                    </div>
                                    <div id="comp1Value" class="small font-mono-num text-secondary text-break"></div>
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <div class="p-3 rounded border border-secondary h-100" style="background: #12161c;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                        <span class="small fw-semibold text-white">Segundo ID de prueba</span>
                                        <span id="comp2Badge" class="badge"></span>
                                    </div>
                                    <div id="comp2Value" class="small font-mono-num text-secondary text-break"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 5. Imagen analizada con botón "Ver" --}}
                <div class="bn-card">
                    <div class="bn-card-header">
                        <div>
                            <h2 class="bn-card-title">
                                <i class="bi bi-image text-warning me-2"></i>Imagen analizada
                            </h2>
                            <small id="analyzedImageFilename" class="text-secondary font-mono-num"></small>
                        </div>
                        <button type="button" id="btnOpenOcrModal" class="btn btn-binance btn-sm" data-bs-toggle="modal" data-bs-target="#ocrDetailModal">
                            <i class="bi bi-eye me-1"></i> Ver
                        </button>
                    </div>
                    <div class="bn-card-body">
                        <div class="ocr-preview-frame mb-3" style="max-height: 250px;">
                            <img id="analyzedThumbImg" src="" alt="Captura analizada" style="max-height: 225px;">
                        </div>

                        <div class="row g-2 small">
                            <div class="col-6">
                                <span class="text-secondary d-block">Estado</span>
                                <span id="summaryStatus" class="text-white fw-semibold"></span>
                            </div>
                            <div class="col-6">
                                <span class="text-secondary d-block">Importe</span>
                                <span id="summaryAmount" class="text-warning font-mono-num fw-semibold"></span>
                            </div>
                            <div class="col-6">
                                <span class="text-secondary d-block">Método de pago</span>
                                <span id="summaryMethod" class="text-white"></span>
                            </div>
                            <div class="col-6">
                                <span class="text-secondary d-block">Alias</span>
                                <span id="summaryAlias" class="text-white font-mono-num"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 6. Modal con información extraída y texto OCR completo --}}
    <div class="modal fade" id="ocrDetailModal" tabindex="-1" aria-labelledby="ocrDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold text-white" id="ocrDetailModalLabel">
                        <i class="bi bi-file-earmark-check text-warning me-2"></i>Información de la transacción extraída
                    </h2>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-4">
                        <h3 class="h6 fw-semibold text-warning mb-3">Información de la transacción extraída</h3>
                        <div class="p-3 rounded border border-secondary" style="background: #12161c;">
                            <dl class="row g-2 small mb-0">
                                <dt class="col-4 text-secondary">Estado</dt>
                                <dd class="col-8 text-white fw-semibold" id="modalFieldStatus">—</dd>

                                <dt class="col-4 text-secondary">Importe</dt>
                                <dd class="col-8 font-mono-num text-warning fw-bold" id="modalFieldAmount">—</dd>

                                <dt class="col-4 text-secondary">Alias</dt>
                                <dd class="col-8 font-mono-num text-white" id="modalFieldAlias">—</dd>

                                <dt class="col-4 text-secondary">UID</dt>
                                <dd class="col-8 font-mono-num text-white" id="modalFieldUid">—</dd>

                                <dt class="col-4 text-secondary">ID de orden</dt>
                                <dd class="col-8 font-mono-num text-warning fw-bold text-break" id="modalFieldOrderId">—</dd>

                                <dt class="col-4 text-secondary">Método de pago</dt>
                                <dd class="col-8 text-white" id="modalFieldMethod">—</dd>

                                <dt class="col-4 text-secondary">Pagado con</dt>
                                <dd class="col-8 font-mono-num text-white mb-0" id="modalFieldPaidWith">—</dd>
                            </dl>
                        </div>
                    </div>

                    <div>
                        <h3 class="h6 fw-semibold text-secondary mb-2">Texto original reconocido por OCR</h3>
                        <pre id="modalRawOcrText" class="ocr-raw-box mb-0"></pre>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('ocrTestForm');
    const fileInput = document.getElementById('receipt_image');
    const pickBtn = document.getElementById('btnPickImage');
    const pickBtnLabel = document.getElementById('btnPickImageLabel');
    const dropzone = document.getElementById('ocrDropzone');
    const previewImg = document.getElementById('ocrPreviewImg');
    const previewPlaceholder = document.getElementById('ocrPreviewPlaceholder');
    const fileNameBadge = document.getElementById('ocrFileNameBadge');
    const selectedFileText = document.getElementById('ocrSelectedFileText');
    const errorAlert = document.getElementById('ocrErrorAlert');

    const verifyBtn = document.getElementById('btnVerifyOcr');
    const verifyDefault = document.getElementById('btnVerifyDefault');
    const verifyLoading = document.getElementById('btnVerifyLoading');

    const emptyStateCard = document.getElementById('ocrEmptyStateCard');
    const resultsWrapper = document.getElementById('ocrResultsWrapper');
    const analyzedThumbImg = document.getElementById('analyzedThumbImg');
    const analyzedImageFilename = document.getElementById('analyzedImageFilename');
    const analyzedAtBadge = document.getElementById('ocrAnalyzedAtBadge');

    const analyzeUrl = @json(route('admin.ocr-test.analyze'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let currentPreviewDataUrl = '';

    const showError = (msg) => {
        errorAlert.textContent = msg;
        errorAlert.classList.remove('d-none');
    };

    const clearError = () => {
        errorAlert.textContent = '';
        errorAlert.classList.add('d-none');
    };

    const setLoading = (isLoading) => {
        verifyBtn.disabled = isLoading;
        verifyDefault.classList.toggle('d-none', isLoading);
        verifyLoading.classList.toggle('d-none', !isLoading);
    };

    const badgeClass = (tone) => {
        switch (tone) {
            case 'green': return 'badge-soft-green';
            case 'red': return 'badge-soft-red';
            case 'amber': return 'badge-soft-amber';
            default: return 'badge-soft-muted';
        }
    };

    const applyComparisonCard = (badgeEl, valueEl, comp) => {
        badgeEl.className = `badge ${badgeClass(comp.badge)}`;
        badgeEl.textContent = comp.label;
        valueEl.textContent = comp.input !== '' ? comp.input : '— Sin ID ingresado —';
    };

    const resetResults = () => {
        resultsWrapper.classList.add('d-none');
        emptyStateCard.classList.remove('d-none');
        analyzedThumbImg.src = '';
        analyzedImageFilename.textContent = '';
        analyzedAtBadge.textContent = '';
        document.getElementById('resExtractedOrderId').textContent = '';
        ['modalFieldStatus', 'modalFieldAmount', 'modalFieldAlias', 'modalFieldUid', 'modalFieldOrderId', 'modalFieldMethod', 'modalFieldPaidWith', 'modalRawOcrText'].forEach((id) => {
            document.getElementById(id).textContent = '—';
        });
    };

    pickBtn.addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', () => {
        clearError();
        resetResults();
        const file = fileInput.files?.[0];
        if (!file) {
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png'];
        const lowerName = (file.name || '').toLowerCase();
        const hasValidExt = lowerName.endsWith('.jpg') || lowerName.endsWith('.jpeg') || lowerName.endsWith('.png');
        if (!allowedTypes.includes(file.type) && !hasValidExt) {
            fileInput.value = '';
            showError('Formato inválido. Selecciona una imagen JPG, JPEG o PNG.');
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            currentPreviewDataUrl = String(e.target?.result || '');
            previewImg.src = currentPreviewDataUrl;
            previewImg.classList.remove('d-none');
            previewPlaceholder.classList.add('d-none');
            dropzone.classList.add('has-file');
            fileNameBadge.textContent = file.name;
            fileNameBadge.classList.remove('d-none');
            selectedFileText.textContent = `Archivo listo: ${file.name}`;
            pickBtnLabel.textContent = 'Reemplazar imagen';
        };
        reader.readAsDataURL(file);
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearError();

        const file = fileInput.files?.[0];
        if (!file) {
            showError('Selecciona una captura de pantalla del comprobante antes de pulsar «Verificar imagen».');
            return;
        }

        setLoading(true);
        resetResults();

        try {
            const payload = new FormData(form);
            const response = await fetch(analyzeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: payload,
            });

            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.ok) {
                const validationMsg = data?.errors
                    ? Object.values(data.errors).flat().join(' ')
                    : (data?.message || 'Error al analizar la imagen con Tesseract OCR.');
                showError(validationMsg);
                return;
            }

            const fields = data.fields || {};
            const comps = data.comparisons || {};

            document.getElementById('resExtractedOrderId').textContent = fields.order_id || 'No identificado';
            applyComparisonCard(
                document.getElementById('comp1Badge'),
                document.getElementById('comp1Value'),
                comps.expected_id_1 || { badge: 'muted', label: 'Sin ingresar', input: '' }
            );
            applyComparisonCard(
                document.getElementById('comp2Badge'),
                document.getElementById('comp2Value'),
                comps.expected_id_2 || { badge: 'muted', label: 'Sin ingresar', input: '' }
            );

            analyzedThumbImg.src = currentPreviewDataUrl;
            analyzedImageFilename.textContent = data.filename || file.name;
            analyzedAtBadge.textContent = data.analyzed_at || '';

            document.getElementById('summaryStatus').textContent = fields.status || 'No identificado';
            document.getElementById('summaryAmount').textContent = fields.amount || 'No identificado';
            document.getElementById('summaryMethod').textContent = fields.payment_method || 'No identificado';
            document.getElementById('summaryAlias').textContent = fields.alias || 'No identificado';

            document.getElementById('modalFieldStatus').textContent = fields.status || 'No identificado';
            document.getElementById('modalFieldAmount').textContent = fields.amount || 'No identificado';
            document.getElementById('modalFieldAlias').textContent = fields.alias || 'No identificado';
            document.getElementById('modalFieldUid').textContent = fields.uid || 'No identificado';
            document.getElementById('modalFieldOrderId').textContent = fields.order_id || 'No identificado';
            document.getElementById('modalFieldMethod').textContent = fields.payment_method || 'No identificado';
            document.getElementById('modalFieldPaidWith').textContent = fields.paid_with || 'No identificado';
            document.getElementById('modalRawOcrText').textContent = data.raw_text || '(Tesseract no devolvió texto)';

            emptyStateCard.classList.add('d-none');
            resultsWrapper.classList.remove('d-none');
        } catch (err) {
            showError('Error de comunicación al enviar la imagen para análisis OCR.');
        } finally {
            setLoading(false);
        }
    });
});
</script>
@endpush
