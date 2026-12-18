<?php

namespace App\Exceptions;

use RuntimeException;

/** A business-rule violation that should be shown to the user as a plain message. */
class StockException extends RuntimeException
{
}
