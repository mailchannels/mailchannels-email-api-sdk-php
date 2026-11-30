<?php

declare(strict_types=1);

namespace MailChannels\Response;

use JsonSerializable;
use MailChannels\Exception\ResponseValidationException;
use MailChannels\Internal\ResponseValidator;

/**
 * One enrolled webhook subscription entry returned by
 * `GET /webhook`. Spec schema: `Webhook` (renamed in the SDK to avoid
 * confusion with {@see \MailChannels\Resource\Webhooks}).
 *
 * Plain value object — not a `Response` subclass.
 */
final class WebhookSubscription implements JsonSerializable
{
    public function __construct(
        public readonly ?string $webhook = null,
        /** Consecutive failed deliveries before a failure alert; null when alerts are disabled. */
        public readonly ?int $failureThreshold = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @throws ResponseValidationException when a present field has the
     *     wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            webhook: ResponseValidator::asNullableString($data, 'webhook'),
            failureThreshold: ResponseValidator::asNullableInt($data, 'failure_threshold'),
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $out = [];
        if ($this->webhook !== null) {
            $out['webhook'] = $this->webhook;
        }
        if ($this->failureThreshold !== null) {
            $out['failure_threshold'] = $this->failureThreshold;
        }
        return $out;
    }
}
