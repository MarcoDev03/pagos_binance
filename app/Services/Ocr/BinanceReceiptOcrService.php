<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use thiagoalessio\TesseractOCR\TesseractOCR;
use Throwable;

class BinanceReceiptOcrService
{
    public function __construct(
        private readonly BinanceReceiptParser $parser,
    ) {}

    /**
     * Verifica si el ejecutable de Tesseract y los archivos de idioma están disponibles.
     *
     * @return array{available: bool, executable: string|null, tessdata_dir: string|null, languages: array<int, string>, message: string}
     */
    public function diagnostics(): array
    {
        $executable = $this->resolveExecutable();
        $tessdataDir = $this->resolveTessdataDir();
        $languages = [];
        $available = false;

        if ($executable !== null) {
            try {
                $ocr = new TesseractOCR();
                $ocr->executable($executable);
                if ($tessdataDir !== null) {
                    $ocr->tessdataDir($tessdataDir);
                }
                $languages = $ocr->availableLanguages();
                if ($tessdataDir !== null) {
                    foreach (glob($tessdataDir . DIRECTORY_SEPARATOR . '*.traineddata') ?: [] as $file) {
                        $langName = pathinfo($file, PATHINFO_FILENAME);
                        if ($langName !== '' && ! in_array($langName, $languages, true)) {
                            $languages[] = $langName;
                        }
                    }
                    sort($languages);
                }
                $available = true;
            } catch (Throwable $e) {
                return [
                    'available' => false,
                    'executable' => $executable,
                    'tessdata_dir' => $tessdataDir,
                    'languages' => [],
                    'message' => 'Tesseract fue encontrado pero respondió con error: ' . $e->getMessage(),
                ];
            }
        }

        return [
            'available' => $available,
            'executable' => $executable,
            'tessdata_dir' => $tessdataDir,
            'languages' => $languages,
            'message' => $available
                ? 'Tesseract OCR operativo (' . implode(', ', $languages) . ').'
                : 'No se encontró un ejecutable compatible de Tesseract OCR en el proyecto ni en el sistema.',
        ];
    }

    /**
     * Ejecuta Tesseract OCR sobre la captura de comprobante, parsea campos de Binance
     * y compara los IDs ingresados como cadenas exactas.
     *
     * @return array{
     *   raw_text: string,
     *   fields: array<string, string>,
     *   comparisons: array{
     *     expected_id_1: array<string, mixed>,
     *     expected_id_2: array<string, mixed>
     *   }
     * }
     */
    public function analyze(string $imageAbsolutePath, ?string $expectedId1 = null, ?string $expectedId2 = null): array
    {
        $executable = $this->resolveExecutable();
        if ($executable === null) {
            throw new \RuntimeException(
                'Tesseract OCR no está disponible o no es ejecutable en este entorno (' . PHP_OS_FAMILY . '). Configura TESSERACT_PATH en .env o instala tesseract-ocr.'
            );
        }

        $preprocessedPath = $this->prepareImageForOcr($imageAbsolutePath);
        $targetPath = $preprocessedPath ?? $imageAbsolutePath;

        try {
            $candidates = [];
            foreach ([(int) config('ocr.psm', 3), 4, 6, 11] as $psm) {
                if (isset($candidates[$psm])) {
                    continue;
                }

                $text = trim($this->runTesseract($targetPath, $executable, $psm));
                if ($text === '' && $preprocessedPath !== null) {
                    $text = trim($this->runTesseract($imageAbsolutePath, $executable, $psm));
                }

                $parsed = $this->parser->parse($text);
                $candidates[$psm] = [
                    'raw_text' => $text,
                    'fields' => $parsed,
                    'score' => $this->scoreParsedFields($parsed),
                ];

                if (
                    $parsed['order_id'] !== BinanceReceiptParser::NOT_IDENTIFIED
                    && $parsed['amount'] !== BinanceReceiptParser::NOT_IDENTIFIED
                    && $parsed['payment_method'] !== BinanceReceiptParser::NOT_IDENTIFIED
                    && $parsed['status'] !== BinanceReceiptParser::NOT_IDENTIFIED
                ) {
                    break;
                }
            }

            // Seleccionar el texto original de la pasada de Tesseract con mayor cantidad de campos identificados
            $best = collect($candidates)->sortByDesc('score')->first() ?? [
                'raw_text' => '',
                'fields' => $this->parser->parse(''),
            ];
            $rawText = (string) $best['raw_text'];
            $fields = $best['fields'];

            // Completar campos faltantes únicamente si otra pasada de Tesseract sobre esta misma imagen los reconoció
            foreach ($candidates as $candidate) {
                foreach ($fields as $key => $val) {
                    $altVal = $candidate['fields'][$key] ?? BinanceReceiptParser::NOT_IDENTIFIED;
                    if ($val === BinanceReceiptParser::NOT_IDENTIFIED && $altVal !== BinanceReceiptParser::NOT_IDENTIFIED) {
                        $fields[$key] = $altVal;
                    }
                }
            }
        } finally {
            if ($preprocessedPath !== null && is_file($preprocessedPath)) {
                @unlink($preprocessedPath);
            }
        }

        return [
            'raw_text' => trim($rawText),
            'fields' => $fields,
            'comparisons' => [
                'expected_id_1' => $this->parser->compareOrderId($expectedId1, $fields['order_id']),
                'expected_id_2' => $this->parser->compareOrderId($expectedId2, $fields['order_id']),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function scoreParsedFields(array $fields): int
    {
        $weights = [
            'order_id' => 4,
            'payment_method' => 2,
            'paid_with' => 2,
            'amount' => 2,
            'status' => 1,
            'alias' => 1,
            'uid' => 1,
        ];

        $score = 0;
        foreach ($weights as $key => $weight) {
            if (($fields[$key] ?? BinanceReceiptParser::NOT_IDENTIFIED) !== BinanceReceiptParser::NOT_IDENTIFIED) {
                $score += $weight;
            }
        }

        return $score;
    }

    private function runTesseract(string $imagePath, string $executable, ?int $overridePsm = null): string
    {
        $ocr = new TesseractOCR($imagePath);
        $ocr->executable($executable);

        $tessdataDir = $this->resolveTessdataDir();
        if ($tessdataDir !== null) {
            $ocr->tessdataDir($tessdataDir);
        }

        $langs = $this->resolveLanguages($executable, $tessdataDir);
        if (! empty($langs)) {
            $ocr->lang(...$langs);
        }

        $psm = $overridePsm ?? (int) config('ocr.psm', 3);
        if ($psm > 0) {
            $ocr->psm($psm);
        }

        $oem = (int) config('ocr.oem', 3);
        if ($oem >= 0) {
            $ocr->oem($oem);
        }

        $ocr->config('preserve_interword_spaces', '1');

        return (string) $ocr->run();
    }

    /**
     * Mejora capturas móviles pequeñas o en modo oscuro de Binance (fondo oscuro -> texto negro sobre fondo blanco)
     * para maximizar la precisión de Tesseract en español y números largos.
     */
    private function prepareImageForOcr(string $sourcePath): ?string
    {
        if (! extension_loaded('gd') || ! is_file($sourcePath)) {
            return null;
        }

        $info = @getimagesize($sourcePath);
        if (! is_array($info)) {
            return null;
        }

        $mime = $info['mime'] ?? '';
        $img = match ($mime) {
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            default => null,
        };

        if (! $img) {
            return null;
        }

        try {
            $width = imagesx($img);
            $height = imagesy($img);

            // Detectar si el comprobante está en modo oscuro muestreando una grilla uniforme
            $avgLuma = $this->estimateAverageLuminance($img, $width, $height);
            if ($avgLuma < 115) {
                imagefilter($img, IMG_FILTER_NEGATE);
            }

            imagefilter($img, IMG_FILTER_GRAYSCALE);

            // Escalar únicamente imágenes muy angostas (< 600px) para evitar agrandar en exceso los títulos grandes
            if ($width > 0 && $width < 600) {
                $scale = min(2.0, 900 / $width);
                $newW = (int) round($width * $scale);
                $newH = (int) round($height * $scale);
                $resized = imagescale($img, $newW, $newH, IMG_BICUBIC);
                if ($resized) {
                    imagedestroy($img);
                    $img = $resized;
                }
            }

            $tempDir = storage_path('app/ocr-temp');
            File::ensureDirectoryExists($tempDir);
            $tempPath = $tempDir . DIRECTORY_SEPARATOR . 'ocr_' . Str::random(16) . '.png';

            if (! imagepng($img, $tempPath, 3)) {
                return null;
            }

            return $tempPath;
        } finally {
            imagedestroy($img);
        }
    }

    private function estimateAverageLuminance(\GdImage $img, int $width, int $height): float
    {
        $steps = 12;
        $sum = 0.0;
        $count = 0;

        for ($gx = 1; $gx < $steps; $gx++) {
            for ($gy = 1; $gy < $steps; $gy++) {
                $x = (int) floor(($width * $gx) / $steps);
                $y = (int) floor(($height * $gy) / $steps);
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $sum += (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
                $count++;
            }
        }

        return $count > 0 ? ($sum / $count) : 255.0;
    }

    private function resolveExecutable(): ?string
    {
        $osFamily = PHP_OS_FAMILY;
        $explicit = config('ocr.executable');
        if (is_string($explicit) && trim($explicit) !== '') {
            $explicit = trim($explicit);
            if ($this->isValidExecutable($explicit, $osFamily)) {
                return $explicit;
            }
        }

        foreach ($this->bundledExecutableCandidates($osFamily) as $candidate) {
            if (is_string($candidate) && $this->isValidExecutable($candidate, $osFamily)) {
                return $candidate;
            }
        }

        $whichCmd = $osFamily === 'Windows' ? 'where tesseract 2>nul' : 'which tesseract 2>/dev/null';
        $found = @shell_exec($whichCmd);
        if (is_string($found) && trim($found) !== '') {
            $firstLine = trim(explode("\n", $found)[0]);
            if ($firstLine !== '' && $this->isValidExecutable($firstLine, $osFamily)) {
                return $firstLine;
            }
        }

        $systemCandidates = $osFamily === 'Windows'
            ? [
                'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
                'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
                getenv('LOCALAPPDATA') ? getenv('LOCALAPPDATA') . '\\Programs\\Tesseract-OCR\\tesseract.exe' : null,
            ]
            : [
                '/usr/bin/tesseract',
                '/usr/local/bin/tesseract',
                '/opt/homebrew/bin/tesseract',
            ];

        foreach (array_filter($systemCandidates) as $candidate) {
            if (is_string($candidate) && $this->isValidExecutable($candidate, $osFamily)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function bundledExecutableCandidates(string $osFamily): array
    {
        $arch = strtolower(php_uname('m'));

        if ($osFamily === 'Windows') {
            return array_values(array_filter([
                config('ocr.executables.windows_x64'),
                base_path('bin/tesseract/windows-x64/tesseract.exe'),
            ], 'is_string'));
        }

        if ($osFamily === 'Linux') {
            if (str_contains($arch, 'aarch64') || str_contains($arch, 'arm64')) {
                return array_values(array_filter([
                    config('ocr.executables.linux_arm64'),
                    base_path('bin/tesseract/linux-arm64/tesseract'),
                ], 'is_string'));
            }

            if (str_contains($arch, 'x86_64') || str_contains($arch, 'amd64')) {
                return array_values(array_filter([
                    config('ocr.executables.linux_x64'),
                    base_path('bin/tesseract/linux-x86_64/tesseract'),
                ], 'is_string'));
            }

            return [];
        }

        if ($osFamily === 'Darwin') {
            return array_values(array_filter([
                config('ocr.executables.darwin'),
                base_path('bin/tesseract/macos/tesseract'),
            ], 'is_string'));
        }

        return [];
    }

    private function isValidExecutable(string $path, string $osFamily): bool
    {
        if (! is_file($path)) {
            return false;
        }

        if ($osFamily !== 'Windows') {
            if (str_ends_with(strtolower($path), '.exe')) {
                return false;
            }
            if (! is_executable($path)) {
                @chmod($path, 0755);
            }

            return is_executable($path);
        }

        return true;
    }

    private function resolveTessdataDir(): ?string
    {
        $candidates = array_values(array_unique(array_filter([
            config('ocr.tessdata_dir'),
            storage_path('app/tessdata'),
        ], 'is_string')));

        foreach ($candidates as $dir) {
            if (
                is_dir($dir)
                && (
                    is_file($dir . DIRECTORY_SEPARATOR . 'spa.traineddata')
                    || is_file($dir . DIRECTORY_SEPARATOR . 'eng.traineddata')
                )
            ) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function resolveLanguages(string $executable, ?string $tessdataDir): array
    {
        $desired = array_values(array_filter(array_map(
            static fn ($l) => trim($l),
            explode('+', (string) config('ocr.languages', 'spa+eng'))
        )));

        try {
            $probe = new TesseractOCR();
            $probe->executable($executable);
            if ($tessdataDir !== null) {
                $probe->tessdataDir($tessdataDir);
            }
            $available = $probe->availableLanguages();
            if ($tessdataDir !== null) {
                foreach (glob($tessdataDir . DIRECTORY_SEPARATOR . '*.traineddata') ?: [] as $file) {
                    $langName = pathinfo($file, PATHINFO_FILENAME);
                    if ($langName !== '' && ! in_array($langName, $available, true)) {
                        $available[] = $langName;
                    }
                }
            }
            $matched = array_values(array_intersect($desired, $available));
            if (! empty($matched)) {
                return $matched;
            }
            if (in_array('eng', $available, true)) {
                return ['eng'];
            }
        } catch (Throwable) {
            // Usar configuración por defecto si falla la consulta previa
        }

        return ['eng'];
    }
}
