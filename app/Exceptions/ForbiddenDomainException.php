<?php

namespace App\Exceptions;

class ForbiddenDomainException extends DomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 403);
    }
}
