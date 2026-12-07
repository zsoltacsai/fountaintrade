<?php

declare(strict_types=1);

namespace App\Updates;

use Carbon\CarbonImmutable;
use JsonException;

final readonly class UpdateRequestWriter
{
    public function __construct(
        private string $inboxDirectory,
        private ?string $signingKey,
        private int $ttl,
    ) {}

    public function configured(): bool
    {
        return $this->secretKey() !== null;
    }

    public function write(string $action, ?string $version, string $requestedBy): string
    {
        $secret = $this->secretKey() ?? throw new UpdatesNotConfigured('UPDATE_REQUEST_SIGNING_KEY is not set or not a valid Ed25519 secret key.');

        if (! is_dir($this->inboxDirectory) || ! is_writable($this->inboxDirectory)) {
            throw new UpdatesNotConfigured('The update request inbox is not writable.');
        }

        $now = CarbonImmutable::now('UTC');
        $id = 'u'.$now->format('YmdHis').'-'.bin2hex(random_bytes(6));

        $request = [
            'v' => 1,
            'id' => $id,
            'action' => $action,
            'requested_by' => mb_substr($requestedBy, 0, 200),
            'issued_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->addSeconds($this->ttl)->format('Y-m-d\TH:i:s\Z'),
        ];

        if ($version !== null) {
            $request['version'] = $version;
        }

        try {
            $json = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new UpdatesNotConfigured('The request could not be encoded.', previous: $exception);
        }

        $signature = base64_encode(sodium_crypto_sign_detached($json, $secret));
        sodium_memzero($secret);

        $this->place($id.'.sig', $signature);

        try {
            $this->place($id.'.json', $json);
        } catch (UpdatesNotConfigured $exception) {
            @unlink(rtrim($this->inboxDirectory, '/').'/'.$id.'.sig');

            throw $exception;
        }

        return $id;
    }

    private function place(string $name, string $contents): void
    {
        $directory = rtrim($this->inboxDirectory, '/');
        $temporary = $directory.'/.'.$name.'.tmp';

        if (file_put_contents($temporary, $contents, LOCK_EX) === false || ! rename($temporary, $directory.'/'.$name)) {
            @unlink($temporary);

            throw new UpdatesNotConfigured('The update request inbox is not writable.');
        }
    }

    /**
     * @return non-empty-string|null
     */
    private function secretKey(): ?string
    {
        if ($this->signingKey === null || $this->signingKey === '') {
            return null;
        }

        $decoded = base64_decode($this->signingKey, true);

        return $decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES ? $decoded : null;
    }
}
