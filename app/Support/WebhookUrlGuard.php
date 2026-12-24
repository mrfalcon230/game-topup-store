<?php

namespace App\Support;

use Closure;

/**
 * Refuses webhook destinations that could reach the server's own network.
 *
 * A reseller chooses the URL we POST catalog events to, and the response status
 * comes back to them in `last_status`, which turns an unchecked URL into a way
 * to scan the inside of the network. Only https is accepted, credentials in the
 * URL are refused, redirects are never followed, and the host is resolved right
 * before every send so a name cannot quietly point inward.
 */
final class WebhookUrlGuard
{
    /** @var (Closure(string): array<int, string>)|null */
    private static ?Closure $resolver = null;

    /**
     * Swap the DNS lookup. Tests use it so the guard's verdict never depends on
     * whatever the machine's resolver happens to answer.
     *
     * @param  (Closure(string): array<int, string>)|null  $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * The checks that need no network: scheme, credentials, literal addresses.
     * Safe to run when a reseller registers a URL.
     */
    public static function problem(?string $url): ?string
    {
        $parts = parse_url((string) $url);

        if (! is_array($parts) || ($parts['host'] ?? '') === '') {
            return 'العنوان مش مفهوم.';
        }

        if (strtolower($parts['scheme'] ?? '') !== 'https') {
            return 'لازم يكون العنوان https.';
        }

        if (($parts['user'] ?? '') !== '' || ($parts['pass'] ?? '') !== '') {
            return 'ممنوع تحط اسم مستخدم أو كلمة مرور في العنوان.';
        }

        $host = trim((string) $parts['host'], '[]');

        if (filter_var($host, FILTER_VALIDATE_IP) !== false && ! self::isPublicIp($host)) {
            return 'العناوين الداخلية أو الخاصة ممنوعة.';
        }

        return null;
    }

    /**
     * The full check, run immediately before the POST. A name that does not
     * resolve is let through: nothing can be reached through it, and a name that
     * does resolve is checked against the private ranges here.
     */
    public static function problemBeforeSend(string $url): ?string
    {
        if ($problem = self::problem($url)) {
            return $problem;
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        foreach (self::addressesFor($host) as $address) {
            if (! self::isPublicIp($address)) {
                return 'العنوان بيشاور على شبكة داخلية.';
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private static function addressesFor(string $host): array
    {
        if (self::$resolver !== null) {
            return array_values((array) (self::$resolver)($host));
        }

        $addresses = gethostbynamel($host) ?: [];

        foreach (dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return $addresses;
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
