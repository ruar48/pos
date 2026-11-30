<?php

namespace App\Support;

use Throwable;

/**
 * Reports real server errors to Laravel's normal log. Requests are not logged:
 * on shared hosting nothing runs in the background to clear the file.
 */
class PosApiLogger
{
    /** Never throws, so a full disk or unwritable log cannot fail a sale. */
    public static function error(Throwable $throwable): void
    {
        try {
            report($throwable);
        } catch (Throwable) {
            // Nothing more can be done.
        }
    }
}
