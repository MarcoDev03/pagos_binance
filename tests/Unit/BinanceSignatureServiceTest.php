<?php

namespace Tests\Unit;

use App\Services\Binance\BinanceSignatureService;
use Tests\TestCase;

class BinanceSignatureServiceTest extends TestCase
{
    public function test_it_generates_valid_hmac_sha256_spot_query_signature(): void
    {
        $service = new BinanceSignatureService();
        $signed = $service->signSpotQuery([
            'symbol' => 'BTCUSDT',
            'timestamp' => 1700000000000,
            'recvWindow' => 5000,
        ], 'test_secret_key');

        $expectedQuery = 'symbol=BTCUSDT&timestamp=1700000000000&recvWindow=5000';
        $expectedSig = hash_hmac('sha256', $expectedQuery, 'test_secret_key');

        $this->assertSame($expectedQuery.'&signature='.$expectedSig, $signed);
    }

    public function test_it_generates_valid_hmac_sha512_binance_pay_headers(): void
    {
        $service = new BinanceSignatureService();
        $body = '{"merchantTradeNo":"9825382937292"}';
        $secret = 'pay_secret_123';

        $headers = $service->buildPayMerchantHeaders('cert_sn_abc', $secret, $body);

        $this->assertSame('application/json', $headers['Content-Type']);
        $this->assertSame('cert_sn_abc', $headers['BinancePay-Certificate-SN']);
        $this->assertSame(32, strlen($headers['BinancePay-Nonce']));

        $payload = $headers['BinancePay-Timestamp']."\n".$headers['BinancePay-Nonce']."\n".$body."\n";
        $expectedSig = strtoupper(hash_hmac('sha512', $payload, $secret));

        $this->assertSame($expectedSig, $headers['BinancePay-Signature']);
    }
}
