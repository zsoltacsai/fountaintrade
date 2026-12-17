<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use SensitiveParameter;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Part\DataPart;

final readonly class ResendClient
{
    private const int MAX_DETAIL_LENGTH = 200;

    public const string REFERENCE_HEADER = 'X-Vendolum-Reference';

    public const string MESSAGE_ID_HEADER = 'X-Resend-Email-ID';

    private const array MANAGED_HEADERS = [
        'from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'date', 'message-id', 'mime-version', 'content-type', 'content-transfer-encoding', 'sender', 'return-path', 'x-vendolum-reference', 'x-resend-email-id',
    ];

    public function __construct(
        private Factory $http,
        #[SensitiveParameter] private ?string $key,
        private string $baseUrl,
        private int $timeout,
        private int $connectTimeout,
    ) {}

    public function send(Email $email, string $idempotencyKey): ?string
    {
        $key = trim((string) $this->key);

        if ($key === '') {
            throw ResendException::notConfigured();
        }

        try {
            $response = $this->http
                ->baseUrl(rtrim($this->baseUrl, '/'))
                ->withToken($key)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey, 'User-Agent' => 'vendolum-mailer'])
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->post('/emails', $this->payload($email));
        } catch (ConnectionException $exception) {
            throw ResendException::unreachable($this->scrub($exception->getMessage(), $key), $exception);
        }

        if ($response->failed()) {
            throw $this->rejection($response, $key);
        }

        $id = $response->json('id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Email $email): array
    {
        $payload = [
            'from' => $this->addresses($email->getFrom())[0] ?? '',
            'to' => $this->addresses($email->getTo()),
            'subject' => $this->singleLine((string) $email->getSubject()),
        ];

        foreach (['cc' => $email->getCc(), 'bcc' => $email->getBcc(), 'reply_to' => $email->getReplyTo()] as $field => $addresses) {
            if ($addresses !== []) {
                $payload[$field] = $this->addresses($addresses);
            }
        }

        if ($email->getHtmlBody() !== null) {
            $payload['html'] = (string) $email->getHtmlBody();
        }

        if ($email->getTextBody() !== null) {
            $payload['text'] = (string) $email->getTextBody();
        }

        $reference = $email->getHeaders()->get(self::REFERENCE_HEADER)?->getBodyAsString();

        if ($reference !== null && $reference !== '') {
            $payload['tags'] = [['name' => 'reference', 'value' => $reference]];
        }

        $headers = $this->headers($email);

        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        $attachments = array_map($this->attachment(...), $email->getAttachments());

        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    /**
     * @param  array<Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map($this->address(...), $addresses));
    }

    private function address(Address $address): string
    {
        $name = $this->singleLine($address->getName());

        if ($name === '') {
            return $address->getEncodedAddress();
        }

        if (preg_match('/^[\p{L}\p{N} ]+$/u', $name) === 1) {
            return $name.' <'.$address->getEncodedAddress().'>';
        }

        return '"'.preg_replace('/["\\\\]/', '\\\\$0', $name).'" <'.$address->getEncodedAddress().'>';
    }

    private function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $value));
    }

    /**
     * @return array<string, string>
     */
    private function headers(Email $email): array
    {
        $headers = [];

        foreach ($email->getHeaders()->all() as $header) {
            if (! in_array(strtolower($header->getName()), self::MANAGED_HEADERS, true)) {
                $headers[$header->getName()] = $this->singleLine($header instanceof UnstructuredHeader ? $header->getValue() : $header->getBodyAsString());
            }
        }

        return $headers;
    }

    /**
     * @return array<string, string>
     */
    private function attachment(DataPart $part): array
    {
        $attachment = [
            'filename' => (string) $part->getFilename(),
            'content' => base64_encode($part->getBody()),
            'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
        ];

        if ($part->getDisposition() === 'inline') {
            $attachment['content_id'] = $part->getContentId();
        }

        return $attachment;
    }

    private function rejection(Response $response, string $key): ResendException
    {
        $name = $response->json('name');
        $detail = $response->json('message');

        return ResendException::rejected(
            $response->status(),
            is_string($name) ? $this->scrub($name, $key) : null,
            is_string($detail) ? mb_substr($this->scrub($detail, $key), 0, self::MAX_DETAIL_LENGTH) : null,
        );
    }

    private function scrub(string $text, string $key): string
    {
        return str_replace($key, '[REDACTED]', $text);
    }
}
