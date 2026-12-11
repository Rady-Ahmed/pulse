<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Throwable;

class SslCertificateInspector
{
    /**
     * Inspect an HTTPS host's TLS certificate expiry and issuer using a pre-validated IP.
     *
     * @return array{expires_at: CarbonImmutable, issuer: string, days_remaining: int}|null
     */
    public function inspect(string $url, ?string $pinnedIp = null): ?array
    {
        $parts = parse_url($url);
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        $target = $pinnedIp ?: $host;
        if (str_contains($target, ':')) {
            $target = '[' . $target . ']';
        }

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ],
        ]);

        try {
            $client = @stream_socket_client(
                "ssl://{$target}:{$port}",
                $errno,
                $errstr,
                5,
                STREAM_CLIENT_CONNECT,
                $context
            );

            if (! $client) {
                return null;
            }

            $params = stream_context_get_params($client);
            fclose($client);

            $cert = $params['options']['ssl']['peer_certificate'] ?? null;
            if (! $cert) {
                return null;
            }

            $parsed = openssl_x509_parse($cert);
            if (! is_array($parsed) || empty($parsed['validTo_time_t'])) {
                return null;
            }

            $expiresAt = CarbonImmutable::createFromTimestampUTC((int) $parsed['validTo_time_t']);
            $issuer = (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? 'Unknown CA');
            $daysRemaining = (int) now()->startOfDay()->diffInDays($expiresAt->startOfDay(), false);

            return [
                'expires_at' => $expiresAt,
                'issuer' => mb_substr($issuer, 0, 255),
                'days_remaining' => $daysRemaining,
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
