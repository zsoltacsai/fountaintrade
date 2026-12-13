<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Security;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\OutboundTargets;

final readonly class SafeOutboundUrl implements OutboundTargets
{
    public const string REASON = 'blocked_address';

    private const int MAX_URL_LENGTH = 500;

    public function __construct(private HostResolver $resolver) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function target(string $url): OutboundTarget
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw $this->blocked();
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])
            || strtolower($parts['scheme']) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw $this->blocked();
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if ($host === '' || strlen($host) > 253) {
            throw $this->blocked();
        }

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            throw $this->blocked();
        }

        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            throw $this->blocked();
        }

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                throw $this->blocked();
            }
        }

        $path = rtrim($parts['path'] ?? '', '/');

        return new OutboundTarget('https://'.$host.$path, $host, $addresses[0]);
    }

    public static function isPublic(string $address): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
                return self::isPublic(inet_ntop(substr($packed, 12)) ?: '');
            }

            $bytes = array_values(unpack('C*', $packed) ?: []);
            $first = $bytes[0];

            if ($packed === str_repeat("\0", 16) || $packed === str_repeat("\0", 15)."\x01"
                || ($first & 0xFE) === 0xFC
                || ($first === 0xFE && ($bytes[1] & 0xC0) === 0x80)
                || ($first === 0xFE && ($bytes[1] & 0xC0) === 0xC0)
                || $first === 0xFF
                || ($first === 0x20 && $bytes[1] === 0x01 && $bytes[2] === 0x0D && $bytes[3] === 0xB8)
                || ($first === 0x01 && $bytes[1] === 0x00 && $bytes[2] === 0x00 && $bytes[3] === 0x00 && $bytes[4] === 0x00 && $bytes[5] === 0x00 && $bytes[6] === 0x00 && $bytes[7] === 0x00)) {
                return false;
            }

            return true;
        }

        [$a, $b, $c] = array_values(unpack('C3', $packed) ?: [0, 0, 0]);

        return ! ($a === 0 || $a === 10 || $a === 127 || $a >= 224
            || ($a === 100 && $b >= 64 && $b <= 127)
            || ($a === 169 && $b === 254)
            || ($a === 172 && $b >= 16 && $b <= 31)
            || ($a === 192 && $b === 168)
            || ($a === 192 && $b === 0 && $c === 0)
            || ($a === 192 && $b === 0 && $c === 2)
            || ($a === 192 && $b === 88 && $c === 99)
            || ($a === 198 && ($b === 18 || $b === 19))
            || ($a === 198 && $b === 51 && $c === 100)
            || ($a === 203 && $b === 0 && $c === 113));
    }

    private function blocked(): InvalidChannelOperation
    {
        return InvalidChannelOperation::because(self::REASON);
    }
}
