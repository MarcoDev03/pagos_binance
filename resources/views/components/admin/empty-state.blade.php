@props([
    'colspan' => 8,
    'title' => 'Sin registros disponibles',
    'message' => 'No se encontraron movimientos reales en la base de datos con los filtros seleccionados.',
])

<tr>
    <td colspan="{{ $colspan }}" class="text-center py-5">
        <div class="text-secondary">
            <i class="bi bi-inbox fs-2 d-block mb-2 opacity-75"></i>
            <div class="fw-semibold text-white">{{ $title }}</div>
            <div class="small mt-1">{{ $message }}</div>
        </div>
    </td>
</tr>
