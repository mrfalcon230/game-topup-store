<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * `/.well-known/security.txt`, the file a researcher looks for first.
 *
 * RFC 9116 wants a contact, an expiry, and a policy. Every value comes from
 * config, because a hard-coded copy is how a shop ends up publishing an address
 * nobody reads and a policy URL that 404s after a domain change.
 */
class SecurityTxtController extends Controller
{
    public function __invoke(): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $contact = (string) config('app.security_contact');

        $lines = [
            'Contact: mailto:'.$contact,
            // A fixed date, not now() + 11 months: an expiry that moves with
            // every request can never tell a reader the file is out of date.
            'Expires: '.(string) config('app.security_txt_expires'),
            'Policy: '.$base.'/security',
            'Preferred-Languages: ar, en',
            'Canonical: '.$base.'/.well-known/security.txt',
        ];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
