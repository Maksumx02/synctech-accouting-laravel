<?php

namespace App\Exceptions;

class NotFoundDomainException extends DomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 404);
    }
}
