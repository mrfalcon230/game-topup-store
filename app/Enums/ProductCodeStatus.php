<?php

namespace App\Enums;

enum ProductCodeStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';

    /**
     * Sold, then refunded after the customer already saw it. It never goes back
     * on the shelf: a code that was shown once cannot be sold twice.
     */
    case Burned = 'burned';
}
