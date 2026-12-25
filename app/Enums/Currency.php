<?php

namespace App\Enums;

use App\Support\Ui;

/**
 * The currencies the store can display and charge in. The exponent is the
 * number of decimal places the currency really uses — zero for the yen and the
 * won, three for the Gulf dinars — because rounding 1.234 KWD to 1.23 loses the
 * customer money.
 *
 * The fourth column of META is units per 1 USD, only a starting point: the
 * scheduled refresh in CurrencyService replaces every rate with a live one.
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
    case LBP = 'LBP';
    case IQD = 'IQD';
    case SYP = 'SYP';
    case YER = 'YER';
    case SDG = 'SDG';
    case LYD = 'LYD';
    case TND = 'TND';
    case DZD = 'DZD';
    case MAD = 'MAD';
    case GBP = 'GBP';
    case CAD = 'CAD';
    case AUD = 'AUD';
    case NZD = 'NZD';
    case ZAR = 'ZAR';
    case NGN = 'NGN';
    case KES = 'KES';
    case GHS = 'GHS';
    case SGD = 'SGD';
    case MYR = 'MYR';
    case PHP = 'PHP';
    case INR = 'INR';
    case PKR = 'PKR';
    case BDT = 'BDT';
    case HKD = 'HKD';
    case CHF = 'CHF';
    case MXN = 'MXN';
    case ARS = 'ARS';
    case CLP = 'CLP';
    case COP = 'COP';
    case PEN = 'PEN';
    case BRL = 'BRL';
    case TRY = 'TRY';
    case RUB = 'RUB';
    case UAH = 'UAH';
    case PLN = 'PLN';
    case SEK = 'SEK';
    case NOK = 'NOK';
    case DKK = 'DKK';
    case CZK = 'CZK';
    case HUF = 'HUF';
    case RON = 'RON';
    case IDR = 'IDR';
    case THB = 'THB';
    case VND = 'VND';
    case JPY = 'JPY';
    case KRW = 'KRW';
    case CNY = 'CNY';
    case TWD = 'TWD';
    case ILS = 'ILS';
    case IRR = 'IRR';

    /**
     * exponent, symbol, Arabic name, units per 1 USD.
     *
     * @var array<string, array{0: int, 1: string, 2: string, 3: float}>
     */
    private const META = [
        'EGP' => [2, 'ج.م', 'جنيه مصري', 49.5],
        'SAR' => [2, 'ر.س', 'ريال سعودي', 3.75],
        'AED' => [2, 'د.إ', 'درهم إماراتي', 3.6725],
        'USD' => [2, '$', 'دولار أمريكي', 1.0],
        'KWD' => [3, 'د.ك', 'دينار كويتي', 0.307],
        'QAR' => [2, 'ر.ق', 'ريال قطري', 3.64],
        'OMR' => [3, 'ر.ع', 'ريال عماني', 0.3845],
        'BHD' => [3, 'د.ب', 'دينار بحريني', 0.376],
        'JOD' => [3, 'د.أ', 'دينار أردني', 0.709],
        'EUR' => [2, '€', 'يورو', 0.92],
        'LBP' => [2, 'ل.ل', 'ليرة لبنانية', 89500],
        'IQD' => [3, 'ع.د', 'دينار عراقي', 1310],
        'SYP' => [2, 'ل.س', 'ليرة سورية', 13000],
        'YER' => [2, 'ر.ي', 'ريال يمني', 530],
        'SDG' => [2, 'ج.س', 'جنيه سوداني', 600],
        'LYD' => [3, 'د.ل', 'دينار ليبي', 4.85],
        'TND' => [3, 'د.ت', 'دينار تونسي', 3.11],
        'DZD' => [2, 'د.ج', 'دينار جزائري', 134],
        'MAD' => [2, 'د.م', 'درهم مغربي', 9.85],
        'GBP' => [2, '£', 'جنيه إسترليني', 0.78],
        'CAD' => [2, 'C$', 'دولار كندي', 1.37],
        'AUD' => [2, 'A$', 'دولار أسترالي', 1.52],
        'NZD' => [2, 'NZ$', 'دولار نيوزيلندي', 1.66],
        'ZAR' => [2, 'R', 'راند جنوب أفريقي', 18.2],
        'NGN' => [2, '₦', 'نايرا نيجيري', 1550],
        'KES' => [2, 'KSh', 'شلن كيني', 129],
        'GHS' => [2, '₵', 'سيدي غاني', 15.3],
        'SGD' => [2, 'S$', 'دولار سنغافوري', 1.34],
        'MYR' => [2, 'RM', 'رينغيت ماليزي', 4.45],
        'PHP' => [2, '₱', 'بيسو فلبيني', 57.5],
        'INR' => [2, '₹', 'روبية هندية', 84],
        'PKR' => [2, '₨', 'روبية باكستانية', 278],
        'BDT' => [2, '৳', 'تاكا بنغلاديشية', 120],
        'HKD' => [2, 'HK$', 'دولار هونغ كونغ', 7.78],
        'CHF' => [2, 'CHF', 'فرنك سويسري', 0.88],
        'MXN' => [2, 'Mex$', 'بيزو مكسيكي', 18.5],
        'ARS' => [2, 'AR$', 'بيزو أرجنتيني', 1000],
        'CLP' => [0, 'CLP$', 'بيزو تشيلي', 950],
        'COP' => [2, 'COL$', 'بيزو كولومبي', 4100],
        'PEN' => [2, 'S/', 'سول بيروفي', 3.75],
        'BRL' => [2, 'R$', 'ريال برازيلي', 5.6],
        'TRY' => [2, '₺', 'ليرة تركية', 34.5],
        'RUB' => [2, '₽', 'روبل روسي', 92],
        'UAH' => [2, '₴', 'هريفنيا أوكرانية', 41],
        'PLN' => [2, 'zł', 'زلوتي بولندي', 4.0],
        'SEK' => [2, 'kr', 'كرونة سويدية', 10.6],
        'NOK' => [2, 'kr', 'كرونة نرويجية', 10.8],
        'DKK' => [2, 'kr', 'كرونة دنماركية', 6.85],
        'CZK' => [2, 'Kč', 'كرونة تشيكية', 23.2],
        'HUF' => [2, 'Ft', 'فورنت مجري', 360],
        'RON' => [2, 'lei', 'ليو روماني', 4.58],
        'IDR' => [2, 'Rp', 'روبية إندونيسية', 15800],
        'THB' => [2, '฿', 'بات تايلندي', 34.5],
        'VND' => [0, '₫', 'دونغ فيتنامي', 25000],
        'JPY' => [0, '¥', 'ين ياباني', 152],
        'KRW' => [0, '₩', 'وون كوري', 1350],
        'CNY' => [2, 'CN¥', 'يوان صيني', 7.2],
        'TWD' => [2, 'NT$', 'دولار تايواني', 32.3],
        'ILS' => [2, '₪', 'شيكل إسرائيلي', 3.7],
        'IRR' => [2, 'ر.إ', 'ريال إيراني', 42000],
    ];

    public function exponent(): int
    {
        return self::META[$this->value][0];
    }

    /**
     * How the currency is written next to the amount in the Arabic storefront.
     */
    public function symbol(): string
    {
        // The symbol follows the reader's script: «ج.م» on an Arabic page, the
        // ISO code on every other one, because «ج.م» in an English sentence is
        // a missing translation, not a currency.
        return Ui::usesArabicDigits() ? self::META[$this->value][1] : $this->value;
    }

    public function nameAr(): string
    {
        return self::META[$this->value][2];
    }

    /**
     * The ten rates the shop started on, kept exactly as they were published:
     * an order priced before the refresh must still read the same afterwards.
     *
     * @var array<string, string>
     */
    private const SEEDED = [
        'EGP' => '1',
        'USD' => '0.02020000',
        'EUR' => '0.01860000',
        'SAR' => '0.07570000',
        'AED' => '0.07410000',
        'KWD' => '0.00620000',
        'QAR' => '0.07350000',
        'OMR' => '0.00777000',
        'BHD' => '0.00760000',
        'JOD' => '0.01430000',
    ];

    /**
     * Seeded starting rates, expressed as units of this currency per 1 EGP.
     * The scheduled refresh replaces them with live ones.
     */
    public function seedRate(): string
    {
        if (isset(self::SEEDED[$this->value])) {
            return self::SEEDED[$this->value];
        }

        return number_format(self::META[$this->value][3] / self::META[self::EGP->value][3], 8, '.', '');
    }
}
