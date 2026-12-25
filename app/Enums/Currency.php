<?php

namespace App\Enums;

/**
 * The currencies the store can display and charge in. The exponent is the
 * number of decimal places the currency really uses — three for the Gulf
 * dinars, two for everything else — because rounding 1.234 KWD to 1.23 loses
 * the customer money.
 */
enum Currency: string
{
    case EGP = 'EGP';
    case SAR = 'SAR';
    case AED = 'AED';
    case USD = 'USD';
    case KWD = 'KWD';
    case QAR = 'QAR';
    case OMR = 'OMR';
    case BHD = 'BHD';
    case JOD = 'JOD';
    case EUR = 'EUR';

    public function exponent(): int
    {
        return match ($this) {
            self::KWD, self::BHD, self::OMR => 3,
            default => 2,
        };
    }

    /**
     * How the currency is written next to the amount in the Arabic storefront.
     */
    public function symbol(): string
    {
        return match ($this) {
            self::EGP => 'ج.م',
            self::SAR => 'ر.س',
            self::AED => 'د.إ',
            self::USD => '$',
            self::KWD => 'د.ك',
            self::QAR => 'ر.ق',
            self::OMR => 'ر.ع',
            self::BHD => 'د.ب',
            self::JOD => 'د.أ',
            self::EUR => '€',
        };
    }

    public function nameAr(): string
    {
        return match ($this) {
            self::EGP => 'جنيه مصري',
            self::SAR => 'ريال سعودي',
            self::AED => 'درهم إماراتي',
            self::USD => 'دولار أمريكي',
            self::KWD => 'دينار كويتي',
            self::QAR => 'ريال قطري',
            self::OMR => 'ريال عماني',
            self::BHD => 'دينار بحريني',
            self::JOD => 'دينار أردني',
            self::EUR => 'يورو',
        };
    }

    /**
     * Seeded starting rates, expressed as units of this currency per 1 EGP.
     * The scheduled refresh replaces them with live ones.
     */
    public function seedRate(): string
    {
        return match ($this) {
            self::EGP => '1',
            self::USD => '0.02020000',
            self::EUR => '0.01860000',
            self::SAR => '0.07570000',
            self::AED => '0.07410000',
            self::KWD => '0.00620000',
            self::QAR => '0.07350000',
            self::OMR => '0.00777000',
            self::BHD => '0.00760000',
            self::JOD => '0.01430000',
        };
    }
}
