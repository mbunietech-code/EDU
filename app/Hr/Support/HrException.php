<?php

namespace App\Hr\Support;

use RuntimeException;

/** A business-rule failure with a message that is safe to show the user. */
class HrException extends RuntimeException
{
}
