<?php

namespace App\Services\Binance;

use RuntimeException;

class BinanceApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $binanceCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $endpoint = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
