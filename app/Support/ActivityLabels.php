<?php

namespace App\Support;

/**
 * Arabic wording for the activity log.
 *
 * The log stores raw database column names and raw enum values, which is right
 * for the audit trail and wrong for an Arabic admin screen: "subtotal_minor"
 * and "status" are noise to a shop owner, and Latin words inside a right-to-left
 * sentence read backwards. This maps the columns we know to the words the owner
 * uses, and leaves anything new visible as-is instead of hiding it.
 */
class ActivityLabels
{
    /** @var array<string, string> */
    public const FIELDS = [
        'status' => 'الحالة',
        'subtotal_minor' => 'الإجمالي',
        'total_minor' => 'الإجمالي بعد الخصم',
        'discount_minor' => 'الخصم',
        'shipping_minor' => 'الشحن',
        'tax_minor' => 'الضريبة',
        'currency' => 'العملة',
        'user_id' => 'المستخدم',
        'order_id' => 'الطلب',
        'product_id' => 'المنتج',
        'product_code_id' => 'الكود',
        'coupon_id' => 'الكوبون',
        'reference' => 'المرجع',
        'notes' => 'ملاحظات',
        'name' => 'الاسم',
        'email' => 'الإيميل',
        'phone' => 'الموبايل',
        'slug' => 'الرابط',
        'price_minor' => 'السعر',
        'stock' => 'المخزون',
        'visible' => 'ظاهر',
        'is_active' => 'مفعّل',
        'enabled' => 'مفعّل',
        'sort_order' => 'الترتيب',
        'low_stock_threshold' => 'حد التنبيه',
        'category_id' => 'الفئة',
        'sku' => 'كود المخزن',
        'image_path' => 'الصورة',
        'description' => 'الوصف',
        'key' => 'الإعداد',
        'value' => 'القيمة',
        'paid_at' => 'تاريخ الدفع',
        'fulfilled_at' => 'تاريخ التسليم',
        'cancelled_at' => 'تاريخ الإلغاء',
        'created_at' => 'تاريخ الإنشاء',
        'updated_at' => 'آخر تعديل',
        'deleted_at' => 'تاريخ الحذف',
        'delivery_note' => 'ملاحظة التسليم',
        'support_email' => 'إيميل الدعم',
        'store_name' => 'اسم المتجر',
        'maintenance_mode' => 'وضع الصيانة',
        'maintenance_message' => 'رسالة الصيانة',
        'default_currency' => 'العملة الافتراضية',
        'terms_note' => 'ملحق الشروط',
        'privacy_note' => 'ملحق الخصوصية',
    ];

    /** @var array<string, string> */
    public const VALUES = [
        'pending' => 'بانتظار الدفع',
        'paid' => 'مدفوع',
        'fulfilled' => 'اتسلّم',
        'recorded' => 'مسجّل',
        'settled' => 'متحصّل',
        'confirmed' => 'متأكد',
        'shipped' => 'اتشحن',
        'delivered' => 'اتسلّم',
        'processing' => 'بيتجهّز',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
        'canceled' => 'ملغي',
        'refunded' => 'مسترد',
        'failed' => 'فشل',
        'expired' => 'منتهي',
        'active' => 'شغال',
        'inactive' => 'متوقف',
        'true' => 'أيوه',
        'false' => 'لأ',
        '1' => 'أيوه',
        '0' => 'لأ',
        'created' => 'إنشاء',
        'updated' => 'تعديل',
        'deleted' => 'حذف',
    ];

    /** @var array<string, string> */
    public const SUBJECTS = [
        'Order' => 'طلب',
        'Product' => 'منتج',
        'Category' => 'فئة',
        'Setting' => 'إعداد',
        'User' => 'مستخدم',
        'DiscountCode' => 'كوبون',
        'Review' => 'تقييم',
        'PaymentGatewaySetting' => 'بوابة دفع',
        'CurrencyRate' => 'عملة',
        'ProductCode' => 'كود',
        'Supplier' => 'مورد',
        'ContactMessage' => 'رسالة',
        'SupportTicket' => 'تذكرة',
    ];

    public static function subject(string $class): string
    {
        return self::SUBJECTS[$class] ?? $class;
    }

    public static function field(string $key): string
    {
        return self::FIELDS[$key] ?? $key;
    }

    /** @var array<string, string> */
    public const CURRENCIES = [
        'EGP' => 'ج.م',
        'USD' => 'دولار',
        'EUR' => 'يورو',
        'SAR' => 'ر.س',
        'AED' => 'د.إ',
        'KWD' => 'د.ك',
        'QAR' => 'ر.ق',
        'OMR' => 'ر.ع',
        'BHD' => 'د.ب',
        'JOD' => 'د.أ',
    ];

    public static function currency(mixed $code): string
    {
        return self::CURRENCIES[(string) $code] ?? (string) $code;
    }

    public static function value(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (! is_scalar($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        $raw = (string) $value;

        return self::VALUES[$raw] ?? $raw;
    }

    /**
     * A change to a settings row puts the setting's own name in the value
     * column, so the value needs the same map as the keys or the owner reads
     * "low_stock_threshold" in the middle of an Arabic sentence.
     */
    public static function forField(string $field, mixed $value): string
    {
        if ($field === 'key' && is_scalar($value) && isset(self::FIELDS[(string) $value])) {
            return self::FIELDS[(string) $value];
        }

        if ($field === 'currency') {
            return self::currency($value);
        }

        // A change of owner is a person: "customer #2" tells the owner more than a
        // bare id, and the name is not in the log row to look up.
        if (str_ends_with($field, '_id') && is_numeric($value)) {
            return 'عميل #'.(int) $value;
        }

        return self::money($field, $value);
    }

    /**
     * Money is stored in minor units. Showing "7500" for 75 EGP is the kind of
     * number that makes an owner distrust the whole screen.
     */
    public static function money(string $field, mixed $value): string
    {
        if (str_ends_with($field, '_minor') && is_numeric($value)) {
            return number_format(((int) $value) / 100, 2);
        }

        return self::value($value);
    }
}
