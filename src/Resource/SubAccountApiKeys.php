<?php

declare(strict_types=1);

namespace MailChannels\Resource;

use MailChannels\Response;
use MailChannels\Response\SubAccountApiKeyListResponse;
use MailChannels\Response\SubAccountApiKeyResponse;

final class SubAccountApiKeys extends AbstractResource
{
    public function create(string $handle): SubAccountApiKeyResponse
    {
        SubAccounts::validateHandle($handle);
        $this->client->config()->logger->info('Creating sub-account API key', ['handle' => $handle]);
        $path = self::encodedPath('sub-account', $handle, 'api-key');
        return new SubAccountApiKeyResponse(
            $this->request('POST', $path),
        );
    }

    public function list(string $handle): SubAccountApiKeyListResponse
    {
        SubAccounts::validateHandle($handle);
        $this->client->config()->logger->info('Listing sub-account API keys', ['handle' => $handle]);
        $path = self::encodedPath('sub-account', $handle, 'api-key');
        return new SubAccountApiKeyListResponse(
            $this->request('GET', $path),
        );
    }

    /**
     * `PATCH /sub-account/{handle}/api-key/{id}` — enable or disable an API
     * key. A disabled key cannot authenticate requests until it is enabled
     * again.
     */
    public function update(string $handle, string|int $keyId, bool $enabled): Response
    {
        SubAccounts::validateHandle($handle);
        $this->client->config()->logger->info('Updating sub-account API key', [
            'handle' => $handle,
            'key_id' => $keyId,
            'enabled' => $enabled,
        ]);
        $path = self::encodedPath('sub-account', $handle, 'api-key', $keyId);
        return $this->request('PATCH', $path, ['enabled' => $enabled]);
    }

    public function delete(string $handle, string|int $keyId): Response
    {
        SubAccounts::validateHandle($handle);
        $this->client->config()->logger->info('Deleting sub-account API key', ['handle' => $handle, 'key_id' => $keyId]);
        $path = self::encodedPath('sub-account', $handle, 'api-key', $keyId);
        return $this->request('DELETE', $path);
    }
}
