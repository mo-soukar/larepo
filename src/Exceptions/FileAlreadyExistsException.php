<?php

namespace Soukar\Larepo\Exceptions;

use Exception;
use Throwable;

class FileAlreadyExistsException extends Exception
{
    public function __construct(string $filename, string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        $message = $message !== '' ? $message : $filename . ' Already Exists';
        parent::__construct($message, $code, $previous);
    }
}
