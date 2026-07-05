<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * How query results are returned. The name is kept from the legacy ReturnType
 * pseudo-enum; AsNone was dropped as it was unused dead weight.
 */
enum ReturnType
{
    case AsModel;
    case AsArray;
}
