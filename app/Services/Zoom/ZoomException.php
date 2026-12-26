<?php

namespace App\Services\Zoom;

use RuntimeException;

/**
 * Zoom said no (wrong keys, missing scope, unknown user) or could not be
 * reached. The message is safe to show to staff: it never holds a key.
 */
class ZoomException extends RuntimeException {}
