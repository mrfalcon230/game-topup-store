<?php

namespace App\Enums;

enum ProductCodeStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
}
