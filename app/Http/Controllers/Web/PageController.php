<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Payments\PaymentGatewayManager;
use Illuminate\Contracts\View\View;

/**
 * The pages a store has to have: who we are, how to reach us, and the three
 * policies a buyer is entitled to read before paying.
 *
 * The words live in lang/{locale}/pages.php, so a page reads in the visitor's
 * language and an English shopper never meets an Arabic paragraph. The shape
 * of a page (which sections exist, in what order) stays here.
 */
class PageController extends Controller
{
    /** The page slugs that exist, and the section keys each one prints. */
    private const PAGES = [
        'about' => ['what', 'delivery', 'payment'],
        'refunds' => ['when_full', 'when_decide', 'how', 'excluded'],
        'terms' => ['account', 'order_payment', 'allowed_use', 'liability'],
        'privacy' => ['collected', 'used_for', 'who_sees', 'rights'],
        'security' => ['protect', 'expected', 'report', 'forbidden', 'incident'],
        'faq' => ['delivery', 'not_working', 'pay_card', 'currency', 'refund'],
    ];

    public function show(string $page, PaymentGatewayManager $gateways): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        $sections = [];
        foreach (self::PAGES[$page] as $key) {
            $sections[$key] = [
                'heading' => __("pages.static.{$page}.sections.{$key}.heading"),
                'body' => __("pages.static.{$page}.sections.{$key}.body"),
            ];
        }

        // What the store can actually take money with, right now. The pages
        // used to name InstaPay, Vodafone Cash and Fawry in fixed copy, so a
        // shop with one live gateway promised four and delivered one.
        $live = $gateways->available();

        if ($live !== []) {
            $names = implode(__('pages.static.list_separator'), array_values($live));

            if (isset($sections['payment'])) {
                $sections['payment']['body'] = __('pages.payment.available', ['gateways' => $names]);
            }
            if (isset($sections['pay_card'])) {
                $sections['pay_card']['body'] = __('pages.payment.gateways', ['gateways' => $names]);
            }
        } else {
            // No gateway is live: say nothing rather than promise a payment
            // method the store cannot take.
            unset($sections['payment'], $sections['pay_card']);
        }

        // The security page names the address a stranger should write to. It
        // comes from config so the page, security.txt and the real mailbox
        // cannot drift apart.
        $contact = (string) config('app.security_contact');
        foreach ($sections as $key => $section) {
            $sections[$key]['body'] = str_replace(':security_email', $contact, $section['body']);
        }

        // The owner can add one section of their own to the terms and privacy
        // pages from the admin panel. The rest of the policy stays in code so a
        // mistyped save cannot empty a page a buyer is entitled to read.
        $extra = Setting::get($page.'_note', '');
        if ($extra !== '' && $extra !== null) {
            $sections['shop_note'] = [
                'heading' => __('pages.static.extra_heading'),
                'body' => $extra,
            ];
        }

        return view('pages.static', [
            'page' => [
                'title' => __("pages.static.{$page}.title"),
                'lead' => __("pages.static.{$page}.lead"),
                'sections' => $sections,
            ],
            'slug' => $page,
        ]);
    }
}
