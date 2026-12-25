<?php

namespace App\Addons\Exceptions;

/**
 * The uploaded zip is not something we are willing to unpack: it escapes its
 * own folder, hides a link, carries an executable, or is simply too big.
 */
class UnsafeArchiveException extends AddonException {}
