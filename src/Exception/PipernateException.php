<?php

declare(strict_types=1);

namespace Pipernate\Exception;

use RuntimeException;

/**
 * Base class for every exception thrown by Pipernate.
 *
 * The legacy library used numeric error codes (9000-9018) mapped through
 * per-class arrays and rendered exceptions as inline HTML. v2 replaces that
 * with plain typed exceptions carrying human-readable messages.
 */
class PipernateException extends RuntimeException
{
}
