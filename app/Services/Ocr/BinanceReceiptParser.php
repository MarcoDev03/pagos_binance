<?php

namespace App\Services\Ocr;

use App\Services\Shop\OrderPaymentVerificationService;

class BinanceReceiptParser
{
    public const NOT_IDENTIFIED = 'No identificado';

    private const NON_ASSET_TOKENS = ['AM', 'PM', 'GB', 'MB', 'KB', 'TB', 'HZ', 'PX', 'MS', 'OK', 'ID'];

    /**
     * Extrae dinámicamente los campos de un comprobante de Binance a partir del texto
     * reconocido por Tesseract OCR, utilizando etiquetas normalizadas y contexto cercano.
     *
     * @return array{
     *   status: string,
     *   amount: string,
     *   alias: string,
     *   uid: string,
     *   order_id: string,
     *   payment_method: string,
     *   paid_with: string
     * }
     */
    public function parse(string $rawText): array
    {
        $rawLines = preg_split('/\R/u', $rawText) ?: [];
        $lines = [];
        foreach ($rawLines as $line) {
            $clean = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($clean !== '') {
                $lines[] = $clean;
            }
        }

        $meaningfulLines = array_values(array_filter(
            $lines,
            fn (string $line): bool => ! $this->isNoiseLine($line)
        ));

        [$status, $statusLineIndex] = $this->extractStatus($meaningfulLines);
        $paidWith = $this->extractPaidWith($meaningfulLines);
        $orderId = $this->extractOrderId($meaningfulLines);
        $paymentMethod = $this->extractPaymentMethod($meaningfulLines);
        $uid = $this->extractUid($meaningfulLines);
        $amount = $this->extractAmount($meaningfulLines, $paidWith);
        $alias = $this->extractAlias($meaningfulLines, $statusLineIndex);

        return [
            'status' => $status,
            'amount' => $amount,
            'alias' => $alias,
            'uid' => $uid,
            'order_id' => $orderId,
            'payment_method' => $paymentMethod,
            'paid_with' => $paidWith,
        ];
    }

    /**
     * Compara estrictamente carácter por carácter los IDs introducidos contra el ID de orden extraído.
     *
     * @return array{
     *   input: string,
     *   status: string,
     *   label: string,
     *   badge: string,
     *   matches: bool|null
     * }
     */
    public function compareOrderId(?string $inputId, string $extractedOrderId): array
    {
        $input = trim((string) ($inputId ?? ''));

        if ($input === '') {
            return [
                'input' => '',
                'status' => 'empty',
                'label' => 'Sin ingresar',
                'badge' => 'muted',
                'matches' => null,
            ];
        }

        if ($extractedOrderId === '' || $extractedOrderId === self::NOT_IDENTIFIED) {
            return [
                'input' => $input,
                'status' => 'not_identified',
                'label' => self::NOT_IDENTIFIED,
                'badge' => 'amber',
                'matches' => false,
            ];
        }

        if ($input === $extractedOrderId) {
            return [
                'input' => $input,
                'status' => 'match',
                'label' => 'Coincide',
                'badge' => 'green',
                'matches' => true,
            ];
        }

        return [
            'input' => $input,
            'status' => 'mismatch',
                'label' => 'No coincide',
            'badge' => 'red',
            'matches' => false,
        ];
    }

    /**
     * Normaliza únicamente para comparar etiquetas (minúsculas, sin acentos ni signos de puntuación),
     * preservando intactos los textos originales para devolver los valores exactos.
     */
    private function normalizeForLabelMatch(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $ascii = strtr($lower, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n',
        ]);
        // Reemplazar puntuación habitual en abreviaturas ("Id. de orden", "N° de orden") por espacio
        $noPunct = preg_replace('/[.\-_:°º|]+/u', ' ', $ascii);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $noPunct));
    }

    /**
     * @param  array<int, string>  $lines
     * @return array{0: string, 1: int|null}
     */
    private function extractStatus(array $lines): array
    {
        // 1. Etiqueta explícita "Estado" / "Status"
        $labeled = $this->extractLabeledValue(
            $lines,
            '/^estado(?:\s+de\s+(?:la\s+)?(?:operacion|transaccion))?\b|^status\b/'
        );
        if ($labeled !== null) {
            $cleaned = $this->stripTrailingNoise($labeled);
            if ($cleaned !== '' && ! $this->isDetailLabel($cleaned)) {
                return [$cleaned, null];
            }
        }

        // 2. Frase real de estado reconocida en cualquier línea del comprobante
        foreach ($lines as $idx => $line) {
            $matched = $this->matchStatusPhrase($line);
            if ($matched !== null) {
                return [$matched, $idx];
            }
        }

        return [self::NOT_IDENTIFIED, null];
    }

    private function matchStatusPhrase(string $line): ?string
    {
        $norm = $this->normalizeForLabelMatch($line);

        // Frases compuestas en español o inglés (ej. "Pago exitoso", "Pago completado", "Transferencia exitosa")
        if (preg_match('/^(?:pago|transferencia|envio|transaccion|operacion|orden|retiro)\s+(?:exitos[oa]|completad[oa]|pendiente|procesando|en\s+proceso|fallid[oa]|cancelad[oa]|reembolsad[oa])$/', $norm)) {
            return $this->stripTrailingNoise($line);
        }

        if (preg_match('/^(?:payment|transfer|order)\s+(?:successful|completed|pending|processing|failed|cancelled)$/', $norm)) {
            return $this->stripTrailingNoise($line);
        }

        if (preg_match('/^(?:completad[oa]|exitos[oa]|pendiente|procesando|en\s+proceso|fallid[oa]|cancelad[oa]|reembolsad[oa]|completed|successful|pending|processing|failed|cancelled)$/', $norm)) {
            return $this->stripTrailingNoise($line);
        }

        if (preg_match('/\b((?:pago|transferencia|envio|transaccion)\s+(?:exitos[oa]|completad[oa])|(?:payment|transfer)\s+(?:successful|completed))\b/iu', $line, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractAmount(array $lines, string $paidWith): string
    {
        // 1. Etiqueta explícita "Importe" / "Monto" / "Cantidad" (nunca "Pagado con")
        $labeled = $this->extractLabeledValue(
            $lines,
            '/^(?:importe|monto|cantidad(?:\s+total)?|amount)\b/'
        );
        if ($labeled !== null) {
            $normalized = $this->normalizeAmountAsset($labeled);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        // 2. Importe destacado en la cabecera del comprobante (antes del bloque de detalles)
        $detailIndex = $this->firstDetailLabelIndex($lines);
        $limit = $detailIndex !== null ? $detailIndex : count($lines);

        for ($i = 0; $i < $limit; $i++) {
            $line = $lines[$i];
            if (preg_match('/^pagado\s+con|^paid\s+with/iu', $this->normalizeForLabelMatch($line))) {
                continue;
            }

            if (preg_match('/^[\+\-]?\s*(\d+(?:[.,]\d+)?)\s*([A-Z]{2,8})$/u', $line, $m)) {
                $asset = strtoupper($m[2]);
                if (! in_array($asset, self::NON_ASSET_TOKENS, true)) {
                    return $this->formatNumberToken($m[1]) . ' ' . $asset;
                }
            }
        }

        // 3. Si el encabezado numérico grande no fue capturado aparte pero existe un importe verificado en "Pagado con"
        if ($paidWith !== self::NOT_IDENTIFIED && $this->normalizeAmountAsset($paidWith) !== null) {
            return $this->normalizeAmountAsset($paidWith) ?? self::NOT_IDENTIFIED;
        }

        return self::NOT_IDENTIFIED;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractAlias(array $lines, ?int $statusLineIndex): string
    {
        // 1. Etiqueta explícita ("Alias", "Destinatario", "Para", "Beneficiario", "Nombre") — nunca "Añadir alias"
        $labeled = $this->extractLabeledValue(
            $lines,
            '/^(?:alias(?:\s+del\s+destinatario)?|destinatario|beneficiario|nombre(?:\s+del\s+destinatario)?|para|recipient)\b/'
        );
        if ($labeled !== null && ! $this->isDetailLabel($labeled) && ! preg_match('/^\d+$/', $labeled) && ! $this->isContactOrEmailLine($labeled)) {
            $cleaned = $this->stripTrailingNoise($labeled);
            if ($cleaned !== '' && ! preg_match('/^(?:UID|ID)\b/iu', $cleaned)) {
                return $cleaned;
            }
        }

        // 2. Ventana contextual del destinatario: debajo del estado (si existe) y antes del bloque de detalles/contacto
        $detailIndex = $this->firstDetailLabelIndex($lines);
        $headerEnd = $detailIndex !== null ? $detailIndex : count($lines);
        $startIdx = $statusLineIndex !== null ? ($statusLineIndex + 1) : 0;

        for ($i = $startIdx; $i < $headerEnd; $i++) {
            $line = $lines[$i];

            // Si llegamos a información de contacto/correo (ej. "A tutvgnial@gmail.com"), detener exploración hacia abajo
            if ($this->isContactOrEmailLine($line)) {
                break;
            }

            if ($this->isStatusLine($line) || $this->isAmountLine($line) || $this->isDetailLabel($line)) {
                continue;
            }

            if (preg_match('/^UID\b/iu', $line) || preg_match('/^\d+$/', $line)) {
                continue;
            }

            $cleaned = $this->stripTrailingNoise($line);
            if ($cleaned !== '' && mb_strlen($cleaned) >= 2 && mb_strlen($cleaned) <= 45 && ! preg_match('/\d{2}:\d{2}/', $cleaned)) {
                return $cleaned;
            }
        }

        // 3. Respaldo específico para identificador Binance User-xxxx si apareciera después
        foreach ($lines as $line) {
            if (preg_match('/\b(User-[A-Za-z0-9_-]{4,32})\b/u', $line, $m)) {
                return $m[1];
            }
        }

        return self::NOT_IDENTIFIED;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractUid(array $lines): string
    {
        foreach ($lines as $idx => $line) {
            $norm = $this->normalizeForLabelMatch($line);

            // Nunca confundir "ID de orden" / "Id. de orden" / "Order ID" ni correos electrónicos con UID
            if (preg_match('/\b(?:i|l|1)?d\s+(?:de\s+(?:la\s+)?)?orden\b|\border\s+id\b|\bn\s+(?:de\s+)?orden\b/', $norm)) {
                continue;
            }
            if ($this->isContactOrEmailLine($line)) {
                continue;
            }

            if (preg_match('/\b(?:UID(?:\s+del\s+destinatario)?|ID\s+de\s+usuario|Binance\s+ID)\b[\s:\-#]*([0-9]{5,20})\b/iu', $line, $m)) {
                return $m[1];
            }

            if (preg_match('/^(?:uid(?:\s+del\s+destinatario)?|id\s+de\s+usuario|binance\s+id)$/', $norm)) {
                $next = $lines[$idx + 1] ?? null;
                if ($next !== null && ! $this->isDetailLabel($next) && ! $this->isContactOrEmailLine($next) && preg_match('/^\s*([0-9]{5,20})\s*$/', $next, $mNext)) {
                    return $mNext[1];
                }
            }
        }

        return self::NOT_IDENTIFIED;
    }

    /**
     * Extrae el ID de orden reconociendo variantes de etiqueta ("ID de orden", "Id. de orden", "Order ID")
     * aunque contengan puntuación o múltiples espacios entre la etiqueta y el valor.
     *
     * @param  array<int, string>  $lines
     */
    private function extractOrderId(array $lines): string
    {
        // Acepta "ID de orden", "Id. de orden", "Id. de la orden", "ID orden", "Order ID", "N° de orden"
        $inlinePattern = '/^(?:(?:i|l|1)d\.?(?:\s+de(?:\s+la)?)?\s+orden|order\s+id|n[°º.]?\s*(?:de\s+)?orden)\b[\s.:\-#|]*(.+)$/iu';
        $labelOnlyNormPattern = '/^(?:(?:i|l|1)d(?:\s+de(?:\s+la)?)?\s+orden|order\s+id|n\s+(?:de\s+)?orden)$/';

        foreach ($lines as $idx => $line) {
            if (preg_match($inlinePattern, $line, $m)) {
                $rawRest = trim($m[1]);

                // Si Tesseract separó bloques numéricos en el mismo renglón (ej. "4692 1258 8580 3069 44"), unir si son solo dígitos
                if (preg_match('/^(\d+(?:\s+\d+)+)$/', $rawRest, $grouped)) {
                    $joined = (string) preg_replace('/\s+/', '', $grouped[1]);
                    if ($this->isValidOrderIdCandidate($joined)) {
                        return $joined;
                    }
                }

                $firstToken = preg_split('/\s+/u', $rawRest)[0] ?? '';
                $candidate = trim($firstToken, ".,:; \t");
                if ($this->isValidOrderIdCandidate($candidate)) {
                    $next = $lines[$idx + 1] ?? null;
                    if ($next !== null && ! $this->isDetailLabel($next) && preg_match('/^\d{2,20}$/', trim($next))) {
                        $candidate .= trim($next);
                    }

                    return $candidate;
                }
            }

            // Valor en el renglón siguiente tras etiqueta sola ("Id. de orden")
            if (preg_match($labelOnlyNormPattern, $this->normalizeForLabelMatch($line))) {
                $next = $lines[$idx + 1] ?? null;
                if ($next !== null && ! $this->isDetailLabel($next)) {
                    $cleanedNext = trim((string) preg_replace('/^[\s.:\-#|]+/u', '', $next));

                    if (preg_match('/^(\d+(?:\s+\d+)+)$/', $cleanedNext, $groupedNext)) {
                        $joined = (string) preg_replace('/\s+/', '', $groupedNext[1]);
                        if ($this->isValidOrderIdCandidate($joined)) {
                            return $joined;
                        }
                    }

                    $firstToken = preg_split('/\s+/u', $cleanedNext)[0] ?? '';
                    $firstToken = trim($firstToken, ".,:; \t");
                    if ($this->isValidOrderIdCandidate($firstToken)) {
                        $afterNext = $lines[$idx + 2] ?? null;
                        if ($afterNext !== null && ! $this->isDetailLabel($afterNext) && preg_match('/^\d{2,20}$/', trim($afterNext))) {
                            $firstToken .= trim($afterNext);
                        }

                        return $firstToken;
                    }
                }
            }
        }

        return self::NOT_IDENTIFIED;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractPaymentMethod(array $lines): string
    {
        $value = $this->extractLabeledValue(
            $lines,
            '/^(?:metodo\s+de\s+pago|payment\s+method)\b/'
        );

        if ($value === null) {
            return self::NOT_IDENTIFIED;
        }

        $cleaned = $this->stripTrailingNoise($value);

        return $cleaned !== '' ? $cleaned : self::NOT_IDENTIFIED;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractPaidWith(array $lines): string
    {
        $value = $this->extractLabeledValue(
            $lines,
            '/^(?:pagado\s+con|paid\s+with)\b/'
        );

        if ($value === null) {
            return self::NOT_IDENTIFIED;
        }

        $normalized = $this->normalizeAmountAsset($value);

        return $normalized ?? ($this->stripTrailingNoise($value) ?: self::NOT_IDENTIFIED);
    }

    /**
     * Busca una etiqueta usando texto normalizado (sin acentos ni puntuación) y extrae el valor original sin alterarlo.
     *
     * @param  array<int, string>  $lines
     */
    private function extractLabeledValue(array $lines, string $normalizedLabelRegex): ?string
    {
        foreach ($lines as $idx => $line) {
            $norm = $this->normalizeForLabelMatch($line);
            if (! preg_match($normalizedLabelRegex, $norm, $match)) {
                continue;
            }

            // Determinar longitud aproximada en palabras de la etiqueta para extraer el resto del texto ORIGINAL intacto
            $wordCount = count(explode(' ', trim($match[0])));
            $origTokens = preg_split('/\s+/u', trim($line), $wordCount + 1);
            $rest = $origTokens[$wordCount] ?? '';
            $rest = trim((string) preg_replace('/^[\s.:\-|]+/u', '', $rest));

            if ($rest !== '' && ! $this->isDetailLabel($rest)) {
                return $rest;
            }

            $next = $lines[$idx + 1] ?? null;
            if ($next !== null && ! $this->isDetailLabel($next)) {
                return $next;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function firstDetailLabelIndex(array $lines): ?int
    {
        foreach ($lines as $idx => $line) {
            if ($this->isDetailLabel($line)) {
                return $idx;
            }
        }

        return null;
    }

    private function isDetailLabel(string $text): bool
    {
        $norm = $this->normalizeForLabelMatch($text);

        return (bool) preg_match(
            '/^(?:(?:i|l|1)?d\s+(?:de\s+(?:la\s+)?)?orden|order\s+id|n\s+(?:de\s+)?orden|metodo\s+de\s+pago|payment\s+method|pagado\s+con|paid\s+with|uid\b|id\s+de\s+usuario|binance\s+id|alias\b|destinatario\b|beneficiario\b|fecha\b|hora\b|estado\b|comision\b|nota\b|importe\b|monto\b)/',
            $norm
        );
    }

    private function isStatusLine(string $line): bool
    {
        return $this->matchStatusPhrase($line) !== null;
    }

    private function isAmountLine(string $line): bool
    {
        if (! preg_match('/^[\+\-]?\s*\d+(?:[.,]\d+)?\s*([A-Z]{2,8})$/u', trim($line), $m)) {
            return false;
        }

        return ! in_array(strtoupper($m[1]), self::NON_ASSET_TOKENS, true);
    }

    private function isContactOrEmailLine(string $line): bool
    {
        return str_contains($line, '@')
            || (bool) preg_match('/^[A-Z]\s+\S+@\S+$/u', trim($line))
            || (bool) preg_match('/^\+?\d{2,4}[\s\-]?\d{3,4}\*{2,}/', trim($line));
    }

    private function isValidOrderIdCandidate(string $token): bool
    {
        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $token)) {
            return false;
        }

        if (! preg_match('/\d/', $token)) {
            return false;
        }

        return ! preg_match('/^(?:Fondos|Binance|Exitoso|Cuenta|Spot)$/i', $token);
    }

    private function normalizeAmountAsset(string $value): ?string
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*([A-Z]{2,8})\b/u', $value, $m)) {
            $asset = strtoupper($m[2]);
            if (! in_array($asset, self::NON_ASSET_TOKENS, true)) {
                return $this->formatNumberToken($m[1]) . ' ' . $asset;
            }
        }

        return null;
    }

    private function formatNumberToken(string $num): string
    {
        $num = trim($num);
        if (str_contains($num, ',') && ! str_contains($num, '.')) {
            $num = str_replace(',', '.', $num);
        }

        return $num;
    }

    private function stripTrailingNoise(string $value): string
    {
        $value = preg_replace('/\b(?:Listo|Enviar otro|Añadir alias|Volver a enviar|Volver al panel|Done|Send Another)\b/iu', '', $value);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    private function isNoiseLine(string $line): bool
    {
        $trimmed = trim($line);
        if ($trimmed === '' || mb_strlen($trimmed) <= 1) {
            return true;
        }

        $norm = $this->normalizeForLabelMatch($trimmed);

        // Hora del teléfono, señal y batería ("17:45", "9:41 AM", "17:45 5G 85%")
        if (preg_match('/^\d{1,2}:\d{2}(?:\s*(?:AM|PM))?(?:\s+(?:\d{1,3}%|4G|5G|LTE|Wi-?Fi|VoLTE|\|{1,3}))*\s*$/i', $trimmed)) {
            return true;
        }

        if (preg_match('/^(?:\d{1,3}%|4G|5G|LTE|Wi-?Fi|VoLTE)(?:\s+(?:\d{1,3}%|4G|5G|LTE|Wi-?Fi))*\s*$/i', $trimmed)) {
            return true;
        }

        // Botones de navegación y acciones UI de la pantalla del comprobante (uno o dos en una línea)
        if (preg_match('/^(?:listo|enviar otro|anadir alias|volver a enviar|volver al panel|compartir|guardar|volver|cerrar|done|send another|share|save)(?:\s+(?:listo|enviar otro|anadir alias|volver a enviar|volver al panel|compartir|guardar|volver|cerrar|done|send another|share|save))*$/', $norm)) {
            return true;
        }

        // Publicidad, promociones y descuentos
        if (preg_match('/(?:descuento|promocion|recompensa|cashback|invita a tus|gana hasta|cupon|sin comisiones por)/', $norm)) {
            return true;
        }

        return false;
    }

    /**
     * Extrae importe numérico normalizado y moneda a partir de los campos parseados ("amount" / "paid_with").
     *
     * @param  array<string, string>  $fields
     * @return array{amount_numeric: ?string, currency: string}
     */
    public function extractAmountAndCurrency(array $fields): array
    {
        foreach ([$fields['amount'] ?? null, $fields['paid_with'] ?? null] as $candidate) {
            if (! is_string($candidate) || $candidate === '' || $candidate === self::NOT_IDENTIFIED) {
                continue;
            }

            if (preg_match('/(\d+(?:[.,]\d+)?)\s*([A-Z]{2,8})\b/i', $candidate, $m)) {
                $num = $this->formatNumberToken($m[1]);
                $normalizedDecimal = OrderPaymentVerificationService::normalizeDecimal($num);
                if ($normalizedDecimal !== null) {
                    return [
                        'amount_numeric' => $normalizedDecimal,
                        'currency' => strtoupper($m[2]),
                    ];
                }
            }
        }

        return [
            'amount_numeric' => null,
            'currency' => self::NOT_IDENTIFIED,
        ];
    }

    public function isNegativeOrPendingStatus(?string $status): array
    {
        $norm = $this->normalizeForLabelMatch((string) ($status ?? ''));
        if ($norm === '' || $norm === $this->normalizeForLabelMatch(self::NOT_IDENTIFIED)) {
            return ['negative' => false, 'pending' => false];
        }

        if (preg_match('/\b(?:fallido|rechazado|cancelado|failed|rejected|cancelled|canceled|error|expirado|expired)\b/', $norm)) {
            return ['negative' => true, 'pending' => false];
        }

        if (preg_match('/\b(?:pendiente|procesando|en proceso|pending|processing)\b/', $norm)) {
            return ['negative' => false, 'pending' => true];
        }

        return ['negative' => false, 'pending' => false];
    }
}
