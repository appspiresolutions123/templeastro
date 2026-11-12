<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule rejected the action. Carries a structured error code (PRD section 21).
 */
class DomainRuleException extends RuntimeException
{
    /**
     * Create a new exception.
     */
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    /**
     * Shorthand constructor.
     */
    public static function because(string $errorCode, string $message): self
    {
        return new self($errorCode, $message);
    }
}
