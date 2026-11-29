<?php

namespace App\Services\Import\Toshiko\Http;

use RuntimeException;

final class FetchException extends RuntimeException
{
    public function __construct(
        public readonly string $url,
        string $reason,
        public readonly ?int $status = null,
    ) {
        parent::__construct($reason.' ['.$url.']');
    }
}
