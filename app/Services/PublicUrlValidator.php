<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class PublicUrlValidator
{
    private const BLOCKED_HOST_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.arpa',
        '.lan',
        '.home',
    ];

    /**
     * Validate that a URL points to a public HTTP/HTTPS endpoint and return resolved connection details.
     *
     * @return array{host: string, port: int, ips: list<string>, primary_ip: string}
     */
    public function resolveAndAssertSafe(string $url): array
    {
        $parts = parse_url(trim($url));

        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            throw ValidationException::withMessages([
                'url' => 'Only valid public HTTP/HTTPS URLs are allowed.',
            ]);
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower(trim($parts['host'], '[]'));

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages([
                'url' => 'URLs containing embedded credentials are not allowed.',
            ]);
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

        if (! in_array($port, [80, 443], true)) {
            throw ValidationException::withMessages([
                'url' => 'Only standard HTTP (80) and HTTPS (443) ports are allowed.',
            ]);
        }

        if ($this->isBlockedHostname($host)) {
            throw ValidationException::withMessages([
                'url' => 'Private, local, and reserved network addresses are blocked.',
            ]);
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! $this->isPublicIp($host)) {
                throw ValidationException::withMessages([
                    'url' => 'Private, local, and reserved IP addresses are blocked.',
                ]);
            }

            return [
                'host' => $host,
                'port' => $port,
                'ips' => [$host],
                'primary_ip' => $host,
            ];
        }

        $ips = $this->resolveHost($host);

        if ($ips === []) {
            throw ValidationException::withMessages([
                'url' => 'The hostname could not be resolved via DNS.',
            ]);
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw ValidationException::withMessages([
                    'url' => 'The hostname resolves to a private, local, or reserved IP address.',
                ]);
            }
        }

        return [
            'host' => $host,
            'port' => $port,
            'ips' => $ips,
            'primary_ip' => $ips[0],
        ];
    }

    /**
     * Assert that a URL is safe without returning resolved DNS data.
     */
    public function assertSafe(string $url): void
    {
        $this->resolveAndAssertSafe($url);
    }

    private function isBlockedHostname(string $host): bool
    {
        if (in_array($host, ['localhost', 'ip6-localhost', 'ip6-loopback', '0.0.0.0', '::', '::1'], true)) {
            return true;
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function resolveHost(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];

        foreach ($records as $record) {
            if (! empty($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        if ($ips === []) {
            $ipv4s = @gethostbynamel($host);
            if (is_array($ipv4s)) {
                $ips = $ipv4s;
            }
        }

        return array_values(array_unique($ips));
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Handle IPv4-mapped IPv6 addresses such as ::ffff:127.0.0.1
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $mapped = substr($ip, 7);
            if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $this->isPublicIp($mapped);
            }
        }

        // Explicitly block CGNAT (100.64.0.0/10) which FILTER_FLAG_NO_RES_RANGE does not exclude
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long !== false) {
                $cgnatStart = ip2long('100.64.0.0');
                $cgnatEnd = ip2long('100.127.255.255');
                if ($long >= $cgnatStart && $long <= $cgnatEnd) {
                    return false;
                }
            }
        }

        return true;
    }
}
