<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Contracts\View\View;

/**
 * The pages a store has to have: who we are, how to reach us, and the three
 * policies a buyer is entitled to read before paying.
 *
 * They are one view with different content, so a new page is a new entry here
 * rather than a new template.
 */
class PageController extends Controller
{
    /** @var array<string, array{title: string, lead: string, sections: array<int, array{0: string, 1: string}>}> */
    private const PAGES = [
        'about' => [
            'title' => 'من نحن',
            'lead' => 'توب أب متجر مصري لبطاقات الألعاب والاشتراكات الرقمية. بنبيع كود، مش حساب، وبنسلّمه في صفحة الطلب بعد الدفع.',
            'sections' => [
                ['إيه اللي بنبيعه', 'بطاقات شحن لمنصات الألعاب والاشتراكات: PlayStation، Xbox، Steam، Google Play، Apple، Nintendo، Roblox، وخدمات تانية. كل منتج مكتوب عليه قيمته بالجنيه المصري، والسعر اللي بتدفعه هو نفس القيمة.'],
                ['الكود بيتسلّم إمتى', 'الكود بيتسلّم في صفحة الطلب بعد تأكيد الدفع، وبيظهر كمان في «حسابي» في أي وقت. لو الكود مشتغلش، بنسترجعه بالكامل.'],
                ['الدفع', 'إنستاباي، فودافون كاش، فوري، وفيزا/ماستركارد. الأسعار بتتحوّل لعملتك وقت العرض، والدفع بالعملة اللي بتظهرلك في صفحة الدفع.'],
            ],
        ],
        'refunds' => [
            'title' => 'سياسة الاسترجاع',
            'lead' => 'الكود الرقمي مش بيتسترجع بعد ما يظهر، إلا لو كان مش شغال. الحالات اللي بنسترجع فيها كاملة مكتوبة تحت.',
            'sections' => [
                ['بنسترجع كامل امتى', 'لو الكود ظهرلك وطلع مش صالح أو مستخدم قبل كده، أو لو القيمة اللي اتشحنت مختلفة عن اللي اشتريته. ده ضمان كامل، ومفيش رسوم.'],
                ['بنسترجع امتى', 'من أول ما تفتح الكود. لو عدّى ١٤ يوم من الشراء وما حاولتش تستخدمه، بنراجع الحالة ونقرر.'],
                ['إزاي', 'ابعتلنا من صفحة «تواصل معنا» برقم الأوردر ووصف الخطأ. بنرد في نفس يوم العمل، والاسترجاع بيرجع لنفس وسيلة الدفع.'],
                ['الحالات اللي مفيش استرجاع فيها', 'لو الكود اتستخدم أو اتحوّل لرصيد في حسابك على المنصة، أو لو المشكلة في حسابك انت مش في الكود.'],
            ],
        ],
        'terms' => [
            'title' => 'شروط الاستخدام',
            'lead' => 'استخدامك للمتجر معناه إنك موافق على الشروط دي. مكتوبة بالعربي عشان تتفهم، ومش بنغيّرها من غير إعلان.',
            'sections' => [
                ['الحساب', 'انت مسؤول عن بيانات حسابك وعن أي طلب بيتعمل بيه. لو شاكك إن حد دخل على حسابك، غيّر الباسورد وكلّمنا.'],
                ['الطلب والدفع', 'الطلب بيتأكد بعد الدفع. السعر اللي بيظهرلك في صفحة الدفع هو اللي بيتحسب، ومش بيتغير بعد كده.'],
                ['الاستخدام المسموح', 'الكروت للاستخدام الشخصي أو الهدايا. إعادة البيع الجماعية أو محاولة استخراج أكواد بأي طريقة آلية ممنوعة.'],
                ['المسؤولية', 'احنا مسؤولين عن تسليم كود صالح. مش مسؤولين عن قرار المنصة بإيقاف حسابك أو تغيير شروطها.'],
            ],
        ],
        'privacy' => [
            'title' => 'سياسة الخصوصية',
            'lead' => 'بنجمع أقل قدر ممكن من البيانات اللي بيلزم لإتمام الطلب وتشغيل الحساب.',
            'sections' => [
                ['اللي بنجمعه', 'الاسم والإيميل ورقم الموبايل لو كتبته، وتفاصيل الطلبات. بيانات الدفع بتتقري من بوابة الدفع ومش بتتخزن عندنا.'],
                ['بنستخدمه في إيه', 'تنفيذ الطلب، وإرسال الكود، والرد على شكاوى الاسترجاع، وحماية المتجر من محاولات الاحتيال.'],
                ['مين بيشوفه', 'فريق الدعم عندنا، وبوابة الدفع بالحد اللي يلزم لعملية الدفع. مش بنبيع البيانات ولا بنشاركها لأي طرف تاني.'],
                ['حقوقك', 'تقدر تطلب نسخة من بياناتك أو مسحها من صفحة «تواصل معنا» بنفس إيميل حسابك.'],
            ],
        ],
        'security' => [
            'title' => 'الأمان في المتجر',
            'lead' => 'بنبيع أكواد ومحافظ رقمية، يعني بياناتك وفلوسك عندنا في النص. الصفحة دي بتقولك إحنا بنحمي إيه، وإيه اللي متوقع منك، وإزاي تبلغنا لو لقيت مشكلة.',
            'sections' => [
                ['إيه اللي بنحميه', 'باسوردك بيتخزن مشفّر ومش بيتطبع في أي سجل. بيانات الدفع بتعدّي على بوابة الدفع مباشرة، إحنا مش بنخزن رقم كارتك. كل اتصال بالموقع على HTTPS، والكوكيز بتتبعت على HTTPS بس.'],
                ['إيه اللي متوقع منك', 'باسورد طويل ومختلف عن أي موقع تاني. لو شاكك إن حد عرف باسوردك، غيّره فورًا من صفحة حسابك. إحنا عمرنا ما بنطلب باسوردك ولا كود التحقق في رسالة أو مكالمة.'],
                ['إزاي تبلغنا عن ثغرة', 'ابعت على :security_email وقول لنا لقيت إيه وإزاي نعيده. هنرد عليك، وهنشتغل على الإصلاح قبل أي كلام علني. من غير إذنك مش هنذكر اسمك.'],
                ['اللي مش مسموح', 'مت حاولش تدخل حساب حد تاني، متشيلش بيانات، ومتعملش اختبار حمل على الموقع الحقيقي. لو محتاج تختبر، كلمنا الأول ونظبط معاك.'],
                ['لو حصلت مشكلة', 'بنحتفظ بنسخ احتياطية يومية، وبنقدر نرجّع المتجر لحالته الطبيعية في دقايق. لو حصل انقطاع أو مشكلة في طلبك، صفحة «تواصل معنا» هي أسرع طريق.'],
            ],
        ],
        'faq' => [
            'title' => 'الأسئلة الشائعة',
            'lead' => 'أكتر حاجة بتتسأل، مع الإجابة المختصرة.',
            'sections' => [
                ['الكود بيوصل إمتى؟', 'في صفحة الطلب بعد تأكيد الدفع، وبيظهر كمان في «حسابي».'],
                ['الكود مش شغال، أعمل إيه؟', 'ابعتلنا رقم الأوردر ووصف الخطأ من صفحة «تواصل معنا»، وهنستبدله أو نسترجع القيمة كاملة.'],
                ['أقدر أدفع بفيزا؟', 'أيوه، فيزا وماستركارد، وكذلك إنستاباي وفودافون كاش وفوري.'],
                ['الأسعار بالجنيه ولا بالدولار؟', 'السعر الأساسي بالجنيه المصري. لو غيّرت العملة من الهيدر، الأسعار بتتحوّل بسعر اليوم، والدفع بالعملة اللي بتظهرلك في صفحة الدفع.'],
                ['أقدر أرجّع الكود؟', 'لو مش شغال، أيوه وبالكامل. لو اتستخدم أو اتحوّل لرصيد، مفيش استرجاع. التفاصيل في سياسة الاسترجاع.'],
            ],
        ],
    ];

    public function show(string $page, \App\Payments\PaymentGatewayManager $gateways): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        $page_ = self::PAGES[$page];

        // What the store can actually take money with, right now. The pages
        // used to name InstaPay, Vodafone Cash and Fawry in fixed copy, so a
        // shop with one live gateway promised four and delivered one.
        $live = $gateways->available();
        $paymentSentence = $live === []
            ? null
            : 'الدفع متاح دلوقتي بـ'.implode('، ', array_values($live)).'. الأسعار بتتحوّل لعملتك وقت العرض، والدفع بالعملة اللي بتظهرلك في صفحة الدفع.';

        if ($paymentSentence !== null) {
            foreach ($page_['sections'] as $index => $section) {
                if ($section[0] === 'الدفع') {
                    $page_['sections'][$index] = ['الدفع', $paymentSentence];
                }
                if ($section[0] === 'أقدر أدفع بفيزا؟') {
                    $page_['sections'][$index] = ['أقدر أدفع بفيزا؟', 'الدفع بيتم بالبوابات المتاحة في صفحة الدفع: '.implode('، ', array_values($live)).'.'];
                }
            }
        } else {
            // No gateway is live: say nothing rather than promise a payment
            // method the store cannot take.
            $page_['sections'] = array_values(array_filter(
                $page_['sections'],
                fn (array $section): bool => ! in_array($section[0], ['الدفع', 'أقدر أدفع بفيزا؟'], true),
            ));
        }

        // The owner can add one section of their own to the terms and privacy
        // pages from the admin panel. The rest of the policy stays in code so a
        // mistyped save cannot empty a page a buyer is entitled to read.
        // The security page names the address a stranger should write to. It
        // comes from config so the page, security.txt and the real mailbox
        // cannot drift apart.
        $contact = (string) config('app.security_contact');
        foreach ($page_['sections'] as $index => $section) {
            $page_['sections'][$index] = [$section[0], str_replace(':security_email', $contact, $section[1])];
        }

        $extra = Setting::get($page.'_note', '');
        if ($extra !== '' && $extra !== null) {
            $page_['sections'][] = ['إضافة من المتجر', $extra];
        }

        return view('pages.static', [
            'page' => $page_,
            'slug' => $page,
        ]);
    }
}
