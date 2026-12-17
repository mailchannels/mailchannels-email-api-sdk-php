<?php

declare(strict_types=1);

namespace MailChannels\Response;

use JsonSerializable;
use MailChannels\Exception\ResponseValidationException;
use MailChannels\Internal\ResponseValidator;

/**
 * One sub-account API key record. Spec schema: `APIKey` (renamed to
 * `SubAccountApiKey` to follow PHP conventions and avoid a one-token
 * top-level class name).
 *
 * `$key` is the full API key on the create endpoint — treat it as a
 * credential — and a partially redacted form on the list endpoint.
 *
 * `$enabled` is false when the key has been disabled with
 * `SubAccountApiKeys::update()`; a disabled key cannot authenticate
 * requests. It is null when the API did not return the field.
 *
 * Plain value object — not a `Response` subclass.
 */
final class SubAccountApiKey implements JsonSerializable
{
    public function __construct(
        public readonly ?int $id = null,
        public readonly ?string $key = null,
        public readonly ?bool $enabled = null,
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
            id: ResponseValidator::asNullableInt($data, 'id'),
            key: ResponseValidator::asNullableString($data, 'key'),
            enabled: ResponseValidator::asNullableBool($data, 'enabled'),
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $out = [];
        if ($this->id !== null) {
            $out['id'] = $this->id;
        }
        if ($this->key !== null) {
            $out['key'] = $this->key;
        }
        if ($this->enabled !== null) {
            $out['enabled'] = $this->enabled;
        }
        return $out;
    }
}
