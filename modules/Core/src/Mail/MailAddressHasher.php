<?php

declare(strict_types=1);

namespace FountainTrade\Core\Mail;

use Illuminate\Contracts\Config\Repository;
use RuntimeException;
use SensitiveParameter;

final readonly class MailAddressHasher
{
    private const string CONTEXT = 'fountaintrade.mail.address-hash.v1';

    public function __construct(private Repository $config) {}

    public function hash(#[SensitiveParameter] string $address): string
    {
        return $this->hashWith($address, $this->derive((string) $this->config->get('app.key')));
    }

    /**
     * @return list<string>
     */
    public function allHashes(#[SensitiveParameter] string $address): array
    {
        $hashes = [$this->hash($address)];
        $previous = $this->config->get('app.previous_keys');

        foreach (is_array($previous) ? $previous : [] as $key) {
            if (is_string($key) && trim($key) !== '') {
                $hashes[] = $this->hashWith($address, $this->derive($key));
            }
        }

        return array_values(array_unique($hashes));
    }

    private function hashWith(#[SensitiveParameter] string $address, #[SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($address)), $key);
    }

    private function derive(#[SensitiveParameter] string $applicationKey): string
    {
        $applicationKey = trim($applicationKey);
        $raw = str_starts_with($applicationKey, 'base64:') ? base64_decode(substr($applicationKey, 7), true) : $applicationKey;

        if ($raw === false || $raw === '') {
            throw new RuntimeException('The application key is required to hash mail addresses.');
        }

        return hash_hmac('sha256', self::CONTEXT, $raw);
    }
}
