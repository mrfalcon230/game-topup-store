<?php

declare(strict_types=1);

namespace PlayerVerify\Support;

/**
 * Tiny cURL wrapper with a per-instance cookie jar.
 *
 * Every request is bounded by the configured timeout (6s by default) and every
 * failure comes back as an array instead of an exception, so one dead upstream
 * can never take the checkout page down.
 */
final class Http
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(
        private readonly int $timeoutSeconds = 6,
        private readonly string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    ) {
    }

    public function setCookie(string $name, string $value): void
    {
        $this->cookies[$name] = $value;
    }

    public function clearCookies(): void
    {
        $this->cookies = [];
    }

    public function get(string $url, array $headers = []): array
    {
        return $this->send('GET', $url, null, $headers);
    }

    public function postJson(string $url, array $payload, array $headers = []): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->send('POST', $url, $body === false ? '{}' : $body, $headers + [
            'Content-Type' => 'application/json',
        ]);
    }

    public function postForm(string $url, array $fields, array $headers = []): array
    {
        return $this->send('POST', $url, http_build_query($fields), $headers + [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ]);
    }

    /**
     * @return array{status:int, body:string, json:mixed, error:?string, ms:int, headers:array<string,string>}
     */
    private function send(string $method, string $url, ?string $body, array $headers): array
    {
        $started = microtime(true);
        $result = [
            'status' => 0,
            'body' => '',
            'json' => null,
            'error' => null,
            'ms' => 0,
            'headers' => [],
        ];

        if (!function_exists('curl_init')) {
            $result['error'] = 'php-curl is not available on this server';

            return $result;
        }

        $responseHeaders = [];
        $ch = curl_init();
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT_MS => min(4000, $this->timeoutSeconds * 1000),
            CURLOPT_TIMEOUT_MS => $this->timeoutSeconds * 1000,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $headerLines[] = $name . ': ' . $value;
        }
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = $name . '=' . $value;
            }
            $headerLines[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $options[CURLOPT_HTTPHEADER] = $headerLines;

        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);

        if ($raw === false) {
            $result['error'] = curl_error($ch);
        } else {
            $result['status'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $result['body'] = (string) $raw;
            $decoded = json_decode((string) $raw, true);
            $result['json'] = is_array($decoded) ? $decoded : null;
        }

        unset($ch);
        $result['ms'] = (int) round((microtime(true) - $started) * 1000);
        $result['headers'] = $responseHeaders;

        if (isset($responseHeaders['set-cookie'])) {
            $cookieParts = explode(';', $responseHeaders['set-cookie']);
            $pair = explode('=', trim($cookieParts[0]), 2);
            if (count($pair) === 2 && $pair[0] !== '') {
                $this->cookies[$pair[0]] = $pair[1];
            }
        }

        return $result;
    }
}
