<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

class OtpNotValidatedException extends Exception
{
    public function __construct(string $message = 'Escribe el código de verificación que enviamos a tu correo antes de ver el token.')
    {
        parent::__construct($message);
    }
}
