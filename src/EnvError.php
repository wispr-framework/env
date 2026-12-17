<?php

declare(strict_types=1);

namespace Wispr\Env;

use RuntimeException;

final class EnvError extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly string $fix = '',
    ) {
        parent::__construct($message);
    }
}
