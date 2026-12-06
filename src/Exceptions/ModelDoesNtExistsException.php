<?php

namespace Soukar\Larepo\Exceptions;

use Exception;
use Throwable;

class ModelDoesNtExistsException extends Exception
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        $message = $message !== '' ? $message : "Model doesn't exist.";
        parent::__construct($message, $code, $previous);
    }
}
