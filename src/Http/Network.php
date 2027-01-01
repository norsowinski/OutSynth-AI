<?php

declare(strict_types=1);

namespace OutSynth\Http;

final class Network
{
    public static function valid(string $range): bool
    {
        [$ip,$bits] = array_pad(explode('/', $range, 2), 2, null);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false && ($bits === null || (ctype_digit($bits) && (int) $bits <= strlen(inet_pton($ip)) * 8));
    }

    public static function matches(string $ip, array $ranges): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        $address = inet_pton($ip);
        foreach ($ranges as $range) {
            if (!self::valid($range)) {
                continue;
            }
            [$net,$bits] = array_pad(explode('/', $range, 2), 2, null);
            $base = inet_pton($net);
            if (strlen($address) !== strlen($base)) {
                continue;
            }
            $prefix = (int) ($bits ?? strlen($base) * 8);
            $bytes = intdiv($prefix, 8);
            if (substr($address, 0, $bytes) !== substr($base, 0, $bytes)) {
                continue;
            }
            if ($prefix % 8 === 0 || ((ord($address[$bytes]) ^ ord($base[$bytes])) >> (8 - $prefix % 8)) === 0) {
                return true;
            }
        }

        return false;
    }

    public static function resolve(string $remote, string $forwarded, array $trusted): string
    {
        if (!filter_var($remote, FILTER_VALIDATE_IP)) {
            throw new \InvalidArgumentException('Invalid peer address');
        }
        $peer = inet_ntop(inet_pton($remote));
        if (strlen($forwarded) > 2048) {
            return $peer;
        }
        foreach (array_reverse(explode(',', $forwarded)) as $hop) {
            if (!self::matches($peer, $trusted)) {
                break;
            }
            $hop = trim($hop);
            if (!filter_var($hop, FILTER_VALIDATE_IP)) {
                return inet_ntop(inet_pton($remote));
            }
            $peer = $hop;
        }

        return inet_ntop(inet_pton($peer));
    }
}
