<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class SafeWebhookUrl implements ValidationRule
{
    /**
     * Validate that a webhook URL targets a public HTTP(S) host rather than an internal address.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isSafe($value)) {
            $fail('The :attribute must be a public HTTP or HTTPS URL and cannot point to a private or local network address.');
        }
    }

    /**
     * Determine whether the supplied URL is safe for server-side outbound delivery.
     */
    public static function isSafe(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if ($host === '') {
            return false;
        }

        $lowerHost = strtolower($host);

        if (
            $lowerHost === 'localhost'
            || str_ends_with($lowerHost, '.localhost')
            || str_ends_with($lowerHost, '.local')
            || str_ends_with($lowerHost, '.internal')
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host);
        }

        $ipv4 = @gethostbynamel($host);

        if (is_array($ipv4)) {
            foreach ($ipv4 as $ip) {
                if (! self::isPublicIp($ip)) {
                    return false;
                }
            }
        }

        $aaaa = @dns_get_record($host, DNS_AAAA);

        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6']) && ! self::isPublicIp($record['ipv6'])) {
                    return false;
                }
            }
        }

        return true;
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
