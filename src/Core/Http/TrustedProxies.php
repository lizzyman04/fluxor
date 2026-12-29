<?php

namespace Fluxor\Core\Http;

/**
 * Reads the client address and scheme that a reverse proxy reports.
 *
 * X-Forwarded-* headers can be sent by anyone, so they count only when the
 * connection comes from a listed proxy: an IP, a CIDR range, or "*" to trust
 * whichever host connects (only safe when clients cannot reach PHP directly).
 */
final class TrustedProxies
{
    /** @var list<string> */
    private array $proxies;

    /**
     * @param string $proxies Comma-separated list
     */
    public function __construct(string $proxies = '')
    {
        $this->proxies = \preg_split('/[\s,]+/', $proxies, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @param array<string,mixed> $server
     */
    public function clientIp(array $server): string
    {
        $ip = (string) ($server['REMOTE_ADDR'] ?? '');

        if (!$this->isTrusted($ip) && !$this->trustsAnyPeer()) {
            return $ip;
        }

        // Each proxy appends the address it saw, so walk back from the right
        // and stop at the first address that is not one of ours.
        $forwarded = \explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''));
        foreach (\array_reverse(\array_map('trim', $forwarded)) as $candidate) {
            if (\filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $ip = $candidate;
            if (!$this->isTrusted($candidate)) {
                break;
            }
        }

        return $ip;
    }

    /**
     * @param array<string,mixed> $server
     */
    public function isSecure(array $server): bool
    {
        $peer = (string) ($server['REMOTE_ADDR'] ?? '');

        if (isset($server['HTTP_X_FORWARDED_PROTO']) && ($this->isTrusted($peer) || $this->trustsAnyPeer())) {
            $protocols = \explode(',', (string) $server['HTTP_X_FORWARDED_PROTO']);

            return \strtolower(\trim(\end($protocols))) === 'https';
        }

        return !empty($server['HTTPS']) && $server['HTTPS'] !== 'off';
    }

    private function trustsAnyPeer(): bool
    {
        return \in_array('*', $this->proxies, true);
    }

    private function isTrusted(string $ip): bool
    {
        foreach ($this->proxies as $proxy) {
            if ($proxy !== '*' && self::inRange($ip, $proxy)) {
                return true;
            }
        }

        return false;
    }

    private static function inRange(string $ip, string $range): bool
    {
        [$network, $prefix] = \explode('/', $range, 2) + [1 => null];
        $address = @\inet_pton($ip);
        $base = @\inet_pton($network);

        if ($address === false || $base === false || \strlen($address) !== \strlen($base)) {
            return false;
        }

        $length = \strlen($base) * 8;
        if ($prefix === null) {
            $bits = $length;
        } elseif (\ctype_digit($prefix) && (int) $prefix <= $length) {
            $bits = (int) $prefix;
        } else {
            return false; // A malformed range must not trust anyone.
        }

        $bytes = \intdiv($bits, 8);
        if (\substr($address, 0, $bytes) !== \substr($base, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;
        $mask = (0xff << (8 - $rest)) & 0xff;

        return $rest === 0 || (\ord($address[$bytes]) & $mask) === (\ord($base[$bytes]) & $mask);
    }
}
