<?php

namespace App\Services\Binance;

use Illuminate\Support\Str;

class BinanceSignatureService
{
    /**
     * Construye los parámetros firmados con HMAC-SHA256 requeridos por Spot, SAPI Wallet, SAPI C2C y SAPI Pay.
     */
    public function signSpotQuery(array $params, string $apiSecret, int $timeOffsetMs = 0, ?int $recvWindow = null): string
    {
        $cleanParams = array_filter($params, static fn ($value) => $value !== null && $value !== '');

        if (! isset($cleanParams['timestamp'])) {
            $cleanParams['timestamp'] = (int) floor(microtime(true) * 1000) + $timeOffsetMs;
        }

        if (! isset($cleanParams['recvWindow'])) {
            $cleanParams['recvWindow'] = min(60000, max(1000, $recvWindow ?? (int) config('binance.recv_window', 5000)));
        }

        $queryString = http_build_query($cleanParams, '', '&', PHP_QUERY_RFC3986);
        $signature = hash_hmac('sha256', $queryString, $apiSecret);

        return $queryString.'&signature='.$signature;
    }

    /**
     * Genera las cabeceras HMAC-SHA512 oficiales de Binance Pay Merchant OpenAPI.
     * Payload oficial: timestamp + "\n" + nonce + "\n" + body + "\n"
     */
    public function buildPayMerchantHeaders(string $certificateSn, string $apiSecret, string $jsonBody): array
    {
        $timestamp = (string) ((int) floor(microtime(true) * 1000));
        $nonce = Str::random(32);

        $payload = $timestamp."\n".$nonce."\n".$jsonBody."\n";
        $signature = strtoupper(hash_hmac('sha512', $payload, $apiSecret));

        return [
            'Content-Type' => 'application/json',
            'BinancePay-Timestamp' => $timestamp,
            'BinancePay-Nonce' => $nonce,
            'BinancePay-Certificate-SN' => $certificateSn,
            'BinancePay-Signature' => $signature,
        ];
    }
}
