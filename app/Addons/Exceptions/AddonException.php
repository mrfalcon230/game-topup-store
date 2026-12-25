<?php

namespace App\Addons\Exceptions;

use RuntimeException;

/**
 * Base class for everything an addon operation can refuse to do.
 */
class AddonException extends RuntimeException {}
