<?php

namespace App\Services\Binance;

use App\Models\BinanceConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class BinanceApiService
{
    private array $timeOffsets = [];

    public function __construct(
        private readonly BinanceSignatureService $signatureService,
    ) {}

    public function getSpotBaseUrl(BinanceConnection $connection): string
    {
        $env = $connection->environment === BinanceConnection::ENV_TESTNET
            ? BinanceConnection::ENV_TESTNET
            : BinanceConnection::ENV_PRODUCTION;

        return rtrim((string) config("binance.endpoints.{$env}.spot_base_url"), '/');
    }

    public function getPayBaseUrl(BinanceConnection $connection): string
    {
        $env = $connection->environment === BinanceConnection::ENV_TESTNET
            ? BinanceConnection::ENV_TESTNET
            : BinanceConnection::ENV_PRODUCTION;

        return rtrim((string) config("binance.endpoints.{$env}.pay_base_url"), '/');
    }

    public function isTestnet(BinanceConnection $connection): bool
    {
        return $connection->environment === BinanceConnection::ENV_TESTNET;
    }

    public function ping(BinanceConnection $connection): bool
    {
        $response = $this->publicGet($connection, '/api/v3/ping');

        return is_array($response);
    }

    public function getServerTimeOffsetMs(BinanceConnection $connection): int
    {
        if (isset($this->timeOffsets[$connection->id])) {
            return $this->timeOffsets[$connection->id];
        }

        try {
            $localBefore = (int) floor(microtime(true) * 1000);
            $data = $this->publicGet($connection, '/api/v3/time');
            $localAfter = (int) floor(microtime(true) * 1000);
            $serverTime = (int) ($data['serverTime'] ?? $localAfter);
            $localMid = (int) floor(($localBefore + $localAfter) / 2);

            return $this->timeOffsets[$connection->id] = $serverTime - $localMid;
        } catch (\Throwable) {
            return $this->timeOffsets[$connection->id] = 0;
        }
    }

    public function publicGet(BinanceConnection $connection, string $path, array $params = []): array
    {
        $url = $this->getSpotBaseUrl($connection).$path;

        return $this->executeWithRetries(function () use ($url, $params, $path) {
            $response = $this->httpClient()
                ->acceptJson()
                ->get($url, $params);

            return $this->parseBinanceResponse($response, $path);
        }, $path);
    }

    public function signedGet(BinanceConnection $connection, string $path, array $params = []): array
    {
        if (! $connection->hasCredentials()) {
            throw new BinanceApiException(
                'La conexión seleccionada no tiene API Key y API Secret configuradas.',
                null,
                null,
                $path
            );
        }

        if ($this->isTestnet($connection) && str_starts_with($path, '/sapi/')) {
            throw new BinanceApiException(
                "El endpoint {$path} (/sapi/*) solo está disponible en entorno Production según la documentación oficial de Binance; Spot Testnet no soporta SAPI.",
                null,
                400,
                $path
            );
        }

        $offset = $this->getServerTimeOffsetMs($connection);
        $baseUrl = $this->getSpotBaseUrl($connection);

        return $this->executeWithRetries(function () use ($connection, $baseUrl, $path, $params, $offset) {
            $queryString = $this->signatureService->signSpotQuery(
                $params,
                (string) $connection->api_secret_encrypted,
                $offset
            );

            $response = $this->httpClient()
                ->acceptJson()
                ->withHeaders([
                    'X-MBX-APIKEY' => (string) $connection->api_key,
                ])
                ->get($baseUrl.$path.'?'.$queryString);

            return $this->parseBinanceResponse($response, $path);
        }, $path);
    }

    /**
     * Petición oficial POST para Binance Pay Merchant OpenAPI (HMAC-SHA512).
     */
    public function payMerchantPost(BinanceConnection $connection, string $path, array $body = []): array
    {
        if (! $connection->hasPayMerchantCredentials()) {
            throw new BinanceApiException(
                'No hay credenciales de Binance Pay Merchant configuradas (Certificate-SN y Secret Key).',
                null,
                null,
                $path
            );
        }

        $jsonBody = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($jsonBody === false) {
            throw new BinanceApiException('No se pudo serializar el cuerpo JSON para Binance Pay.', null, null, $path);
        }

        $url = $this->getPayBaseUrl($connection).$path;

        return $this->executeWithRetries(function () use ($connection, $url, $jsonBody, $path) {
            $headers = $this->signatureService->buildPayMerchantHeaders(
                (string) $connection->pay_api_key,
                (string) $connection->pay_api_secret_encrypted,
                $jsonBody
            );

            $response = $this->httpClient()
                ->withHeaders($headers)
                ->withBody($jsonBody, 'application/json')
                ->post($url);

            $data = $this->parseBinanceResponse($response, $path);

            if (($data['status'] ?? null) === 'FAIL') {
                throw new BinanceApiException(
                    (string) ($data['errorMessage'] ?? 'Binance Pay devolvió estado FAIL.'),
                    isset($data['code']) && is_numeric($data['code']) ? (int) $data['code'] : null,
                    $response->status(),
                    $path
                );
            }

            return $data;
        }, $path);
    }

    /**
     * Prueba conectividad, sincronía horaria y autenticación real contra Binance.
     */
    public function testConnection(BinanceConnection $connection): array
    {
        if (! $connection->hasCredentials()) {
            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_UNCONFIGURED,
                'last_error' => 'Faltan credenciales API Key / API Secret.',
            ])->save();

            return [
                'ok' => false,
                'status' => BinanceConnection::STATUS_UNCONFIGURED,
                'message' => 'Configura tu API Key y API Secret antes de probar la conexión.',
            ];
        }

        try {
            $this->ping($connection);
            $offsetMs = $this->getServerTimeOffsetMs($connection);
            $account = $this->signedGet($connection, '/api/v3/account');

            $permissions = $account['permissions'] ?? [];
            $canWithdraw = (bool) ($account['canWithdraw'] ?? false);
            $canTrade = (bool) ($account['canTrade'] ?? false);

            $warnings = [];
            if ($canWithdraw) {
                $warnings[] = 'Advertencia de seguridad: la API Key tiene permiso de retiros habilitado. Se recomienda usar una API Key estrictamente de solo lectura.';
            }
            if ($canTrade) {
                $warnings[] = 'Nota de seguridad: la API Key tiene permiso de trading habilitado. Esta aplicación solo realiza lecturas, pero se recomienda restringir a solo lectura en Binance.';
            }

            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_CONNECTED,
                'last_connection_at' => now(),
                'last_error' => null,
            ])->save();

            return [
                'ok' => true,
                'status' => BinanceConnection::STATUS_CONNECTED,
                'message' => 'Conexión autenticada correctamente con Binance API.',
                'environment' => $connection->environment,
                'server_time_offset_ms' => $offsetMs,
                'account_type' => $account['accountType'] ?? 'SPOT',
                'permissions' => $permissions,
                'balances_count' => count($account['balances'] ?? []),
                'pay_merchant_configured' => $connection->hasPayMerchantCredentials(),
                'warnings' => $warnings,
            ];
        } catch (BinanceApiException $e) {
            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_ERROR,
                'last_error' => $e->getMessage(),
            ])->save();

            return [
                'ok' => false,
                'status' => BinanceConnection::STATUS_ERROR,
                'message' => $e->getMessage(),
                'code' => $e->binanceCode,
                'http_status' => $e->httpStatus,
            ];
        } catch (\Throwable $e) {
            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_ERROR,
                'last_error' => 'Error de red o comunicación con Binance.',
            ])->save();

            return [
                'ok' => false,
                'status' => BinanceConnection::STATUS_ERROR,
                'message' => 'No se pudo completar la prueba de conexión: '.$e->getMessage(),
            ];
        }
    }

    private function httpClient(): PendingRequest
    {
        $client = Http::timeout((int) config('binance.timeout', 20));
        $caBundle = config('binance.ca_bundle');

        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle)) {
            $client = $client->withOptions(['verify' => $caBundle]);
        }

        return $client;
    }

    private function executeWithRetries(callable $callback, string $path): array
    {
        $attempts = 0;
        $maxAttempts = 3;

        while ($attempts < $maxAttempts) {
            $attempts++;

            try {
                return $callback();
            } catch (ConnectionException $e) {
                if ($attempts >= $maxAttempts) {
                    throw new BinanceApiException(
                        'Error de red al conectar con Binance API: '.$e->getMessage(),
                        null,
                        null,
                        $path,
                        $e
                    );
                }
                usleep(350_000 * $attempts);
            } catch (BinanceApiException $e) {
                // Reintentar solo ante rate limit (429) o error temporal 5xx
                if (in_array($e->httpStatus, [429, 500, 502, 503, 504], true) && $attempts < $maxAttempts) {
                    usleep(500_000 * $attempts);
                    continue;
                }
                throw $e;
            }
        }

        throw new BinanceApiException('Se excedieron los reintentos permitidos hacia Binance API.', null, null, $path);
    }

    private function parseBinanceResponse(Response $response, string $path): array
    {
        $status = $response->status();
        $json = $response->json();

        if (! $response->successful()) {
            $code = is_array($json) && isset($json['code']) && is_numeric($json['code']) ? (int) $json['code'] : null;
            $msg = is_array($json)
                ? ($json['msg'] ?? $json['message'] ?? $json['errorMessage'] ?? "HTTP {$status}")
                : "HTTP {$status}";

            throw new BinanceApiException(
                "Binance API error ({$status}".($code !== null ? ", code {$code}" : '')."): {$msg}",
                $code,
                $status,
                $path
            );
        }

        if (! is_array($json)) {
            throw new BinanceApiException("Respuesta inesperada (no JSON) desde {$path}.", null, $status, $path);
        }

        // Algunos endpoints SAPI/C2C devuelven HTTP 200 con code de error distinto de 000000/0
        if (isset($json['code']) && ! in_array((string) $json['code'], ['0', '000000'], true)) {
            $msg = (string) ($json['message'] ?? $json['msg'] ?? $json['errorMessage'] ?? 'Error reportado por Binance SAPI');
            throw new BinanceApiException(
                "Binance SAPI error (code {$json['code']}): {$msg}",
                is_numeric($json['code']) ? (int) $json['code'] : null,
                $status,
                $path
            );
        }

        return $json;
    }
}
