<?php

declare(strict_types=1);

namespace Modules\CRM\Exceptions;

use RuntimeException;

class CrmConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'crm_conflict',
        public readonly array $context = [],
    ) {
        parent::__construct($message, 409);
    }
}
