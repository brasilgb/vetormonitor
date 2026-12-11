<?php

namespace App\Services\Probes;

use Illuminate\Support\Carbon;

/**
 * Abre o TLS no nginx com o SNI de cada domínio e lê o certificado entregue de fato ao visitante:
 * pega renovação que não recarregou o nginx, certificado errado no server block e expiração.
 */
class CertificateProbe
{
    /** @return array{domain: string, ok: bool, expires_at: ?string, days_left: ?int, issuer: ?string, error: ?string} */
    public function check(string $domain): array
    {
        $result = ['domain' => $domain, 'ok' => false, 'expires_at' => null, 'days_left' => null, 'issuer' => null, 'error' => null];
        $context = stream_context_create(['ssl' => [
            'peer_name' => $domain, 'SNI_enabled' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'capture_peer_cert' => true,
        ]]);
        $target = sprintf('ssl://%s:%d', config('monitor.tls.host'), config('monitor.tls.port'));
        $socket = @stream_socket_client($target, $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            return [...$result, 'error' => 'Falha no handshake TLS'.($error ? ": {$error}" : '.')];
        }

        $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);
        $parsed = $certificate ? openssl_x509_parse($certificate) : false;

        if (! is_array($parsed) || ! isset($parsed['validTo_time_t'])) {
            return [...$result, 'error' => 'Certificado ilegível.'];
        }

        $expires = Carbon::createFromTimestampUTC((int) $parsed['validTo_time_t']);
        $names = array_map(fn (string $name): string => strtolower(trim(substr($name, 4))), array_filter(
            explode(',', (string) ($parsed['extensions']['subjectAltName'] ?? '')),
            fn (string $entry): bool => str_starts_with(trim($entry), 'DNS:'),
        ));
        $names = array_map('trim', $names);
        $covers = collect($names)->contains(fn (string $name): bool => $name === strtolower($domain)
            || (str_starts_with($name, '*.') && str_ends_with(strtolower($domain), substr($name, 1)) && substr_count($domain, '.') === substr_count($name, '.')));

        return [
            'domain' => $domain,
            'ok' => $covers,
            'expires_at' => $expires->toIso8601String(),
            'days_left' => (int) floor(now()->diffInSeconds($expires, false) / 86400),
            'issuer' => $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? null,
            'error' => $covers ? null : 'O certificado entregue não cobre este domínio.',
        ];
    }
}
