<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ocr\BinanceReceiptOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class OcrTestController extends Controller
{
    public function __construct(
        private readonly BinanceReceiptOcrService $ocrService,
    ) {}

    public function index(): View
    {
        return view('admin.ocr-test.index', [
            'diagnostics' => $this->ocrService->diagnostics(),
        ]);
    }

    public function analyze(Request $request): JsonResponse
    {
        $maxKb = (int) config('ocr.max_image_kb', 8192);

        $validated = $request->validate([
            'expected_id_1' => ['nullable', 'string', 'max:100'],
            'expected_id_2' => ['nullable', 'string', 'max:100'],
            'receipt_image' => ['required', 'file', 'mimes:jpg,jpeg,png', "max:{$maxKb}"],
        ], [
            'receipt_image.required' => 'Selecciona una captura de pantalla del comprobante antes de verificar.',
            'receipt_image.file' => 'El archivo enviado no es válido.',
            'receipt_image.mimes' => 'Formato no admitido. Sube una imagen JPG, JPEG o PNG.',
            'receipt_image.max' => 'La imagen supera el tamaño máximo permitido.',
        ]);

        $file = $request->file('receipt_image');
        $tempDir = storage_path('app/ocr-temp');
        File::ensureDirectoryExists($tempDir);

        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $tempFilename = 'upload_' . Str::random(16) . '.' . $extension;
        $file->move($tempDir, $tempFilename);
        $tempAbsolutePath = $tempDir . DIRECTORY_SEPARATOR . $tempFilename;

        try {
            $analysis = $this->ocrService->analyze(
                $tempAbsolutePath,
                $validated['expected_id_1'] ?? null,
                $validated['expected_id_2'] ?? null
            );

            return response()->json([
                'ok' => true,
                'filename' => $file->getClientOriginalName(),
                'analyzed_at' => now()->format('Y-m-d H:i:s'),
                'raw_text' => $analysis['raw_text'],
                'fields' => $analysis['fields'],
                'comparisons' => $analysis['comparisons'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'No se pudo procesar el reconocimiento OCR: ' . $e->getMessage(),
            ], 422);
        } finally {
            if (is_file($tempAbsolutePath)) {
                @unlink($tempAbsolutePath);
            }
        }
    }
}
