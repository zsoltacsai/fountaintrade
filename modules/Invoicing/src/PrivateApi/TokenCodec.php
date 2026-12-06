<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class TokenCodec
{
    private const string KEY_ID_PATTERN = '[a-f0-9]{12}';

    private const string SECRET_PATTERN = '[A-Za-z0-9_-]{43}';

    public function __construct(private ConfigRepository $config) {}

    /**
     * @return array{keyId: string, hash: string, raw: string}
     */
    public function generate(): array
    {
        $keyId = bin2hex(random_bytes(6));
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [
            'keyId' => $keyId,
            'hash' => $this->hash($secret),
            'raw' => sprintf('%s_%s.%s', $this->prefix(), $keyId, $secret),
        ];
    }

    /**
     * @return array{keyId: string, secret: string}|null
     */
    public function parse(?string $authorization): ?array
    {
        if ($authorization === null || ! str_starts_with($authorization, 'Bearer ')) {
            return null;
        }

        $token = substr($authorization, 7);
        $pattern = sprintf('/^%s_(%s)\.(%s)$/', preg_quote($this->prefix(), '/'), self::KEY_ID_PATTERN, self::SECRET_PATTERN);

        if (preg_match($pattern, $token, $matches) !== 1) {
            return null;
        }

        return ['keyId' => $matches[1], 'secret' => $matches[2]];
    }

    public function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private function prefix(): string
    {
        return (string) $this->config->get('invoicing.private_api.token_prefix', 'vdl');
    }
}
