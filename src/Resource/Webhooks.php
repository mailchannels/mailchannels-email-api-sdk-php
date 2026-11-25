<?php

declare(strict_types=1);

namespace MailChannels\Resource;

use MailChannels\Enum\WebhookBatchStatus;
use MailChannels\Exception\ValidationException;
use MailChannels\Response;
use MailChannels\Response\WebhookBatchListResponse;
use MailChannels\Response\WebhookListResponse;
use MailChannels\Response\WebhookPublicKeyResponse;
use MailChannels\Response\WebhookResendResponse;
use MailChannels\Response\WebhookValidationResultsResponse;

/**
 * Webhook subscription management. For inbound signature verification, see
 * {@see \MailChannels\Webhook\Verifier} — those helpers are stateless and do
 * not need a Client instance.
 */
final class Webhooks extends AbstractResource
{
    public function list(): WebhookListResponse
    {
        return new WebhookListResponse($this->request('GET', '/webhook'));
    }

    /**
     * `$failureThreshold` is the number of consecutive failed deliveries
     * before a failure alert is triggered. Omit it to leave alerts disabled.
     *
     * The API answers 201 instead of 204 when the webhook was enrolled but
     * the threshold could not be set. The SDK logs a warning in that case;
     * check `$response->statusCode` and call {@see update()} to set it.
     */
    public function create(string $endpoint, ?int $failureThreshold = null): Response
    {
        self::validateEndpoint($endpoint);
        $logger = $this->client->config()->logger;
        $logger->info('Creating webhook', [
            'endpoint' => self::maskEndpoint($endpoint),
            'failure_threshold' => $failureThreshold,
        ]);
        $response = $this->request(
            'POST',
            '/webhook',
            self::compactOrNull(['failure_threshold' => $failureThreshold]),
            ['endpoint' => $endpoint],
        );
        if ($failureThreshold !== null && $response->statusCode === 201) {
            $logger->warning('Webhook enrolled but its failure threshold was not set', [
                'endpoint' => self::maskEndpoint($endpoint),
                'failure_threshold' => $failureThreshold,
            ]);
        }
        return $response;
    }

    /**
     * `PATCH /webhook` — update the settings of an enrolled webhook.
     *
     * `$endpoint` must match the webhook URL exactly as returned by
     * {@see list()}. `$failureThreshold` must be 1 or greater; use
     * {@see deleteFailureThreshold()} to disable failure alerts. The API
     * rejects a lower value, which surfaces as `InvalidRequestException`.
     */
    public function update(string $endpoint, int $failureThreshold): Response
    {
        $this->client->config()->logger->info('Updating webhook', [
            'endpoint' => self::maskEndpoint($endpoint),
            'failure_threshold' => $failureThreshold,
        ]);
        return $this->request(
            'PATCH',
            '/webhook',
            ['failure_threshold' => $failureThreshold],
            ['endpoint' => $endpoint],
        );
    }

    /**
     * `DELETE /webhook/failure-threshold` — disable failure alerts for an
     * enrolled webhook. The webhook stays enrolled and keeps receiving events.
     */
    public function deleteFailureThreshold(string $endpoint): Response
    {
        $this->client->config()->logger->info('Deleting webhook failure threshold', [
            'endpoint' => self::maskEndpoint($endpoint),
        ]);
        return $this->request('DELETE', '/webhook/failure-threshold', null, ['endpoint' => $endpoint]);
    }

    /**
     * Webhook URLs often carry credentials in the userinfo, path or query,
     * so only the scheme and host are logged.
     */
    private static function maskEndpoint(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return 'unparseable endpoint';
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        return $parts['scheme'] . '://' . $parts['host'] . $port;
    }

    /**
     * Validate that an endpoint is a well-formed http(s) URL. MailChannels
     * delivers webhook events over HTTP(S) only; other schemes are rejected
     * before the request is sent.
     */
    public static function validateEndpoint(string $endpoint): void
    {
        if (filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            throw new ValidationException(
                "Webhook endpoint '{$endpoint}' is not a valid URL.",
                errorCode: 'InvalidWebhookEndpoint',
            );
        }
        $scheme = strtolower((string) parse_url($endpoint, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new ValidationException(
                "Webhook endpoint scheme must be http or https; got '{$scheme}'.",
                errorCode: 'InvalidWebhookEndpoint',
            );
        }
    }

    public function deleteAll(): Response
    {
        $this->client->config()->logger->info('Deleting all webhooks');
        return $this->request('DELETE', '/webhook');
    }

    /**
     * @param list<WebhookBatchStatus|string>|null $statuses
     */
    public function batches(
        ?string $createdAfter = null,
        ?string $createdBefore = null,
        ?array $statuses = null,
        ?string $webhook = null,
        ?int $limit = null,
        ?int $offset = null,
    ): WebhookBatchListResponse {
        $resolvedStatuses = $statuses === null ? null : array_map(
            static fn ($s) => $s instanceof WebhookBatchStatus ? $s->value : (string) $s,
            $statuses,
        );
        $query = self::compactOrNull([
            'created_after' => $createdAfter,
            'created_before' => $createdBefore,
            'statuses' => $resolvedStatuses,
            'webhook' => $webhook,
            'limit' => $limit,
            'offset' => $offset,
        ]);
        return new WebhookBatchListResponse(
            $this->request('GET', '/webhook-batch', null, $query),
        );
    }

    /** `POST /webhook-batch/{batch_id}/resend` — synchronously re-deliver a failed batch. */
    public function resendBatch(int $batchId): WebhookResendResponse
    {
        $this->client->config()->logger->info('Resending webhook batch', ['batch_id' => $batchId]);
        $path = self::encodedPath('webhook-batch', $batchId, 'resend');
        return new WebhookResendResponse(
            $this->request('POST', $path),
        );
    }

    /** `GET /webhook/public-key?id=...` — does not require an API key. */
    public function publicKey(string $keyId): WebhookPublicKeyResponse
    {
        return new WebhookPublicKeyResponse(
            $this->request('GET', '/webhook/public-key', null, ['id' => $keyId], requireApiKey: false),
        );
    }

    public function validate(?string $requestId = null): WebhookValidationResultsResponse
    {
        $payload = self::compactOrNull(['request_id' => $requestId]);
        return new WebhookValidationResultsResponse(
            $this->request('POST', '/webhook/validate', $payload),
        );
    }
}
