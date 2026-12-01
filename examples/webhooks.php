<?php

declare(strict_types=1);

/**
 * Manage MailChannels webhook subscriptions. For the *receiving* side
 * (verifying inbound webhook signatures), see webhook-verify.php in this
 * directory.
 */

require __DIR__ . '/../vendor/autoload.php';

use MailChannels\Client;
use MailChannels\Enum\WebhookBatchStatus;

$apiKey   = getenv('MAILCHANNELS_API_KEY');
$endpoint = getenv('WEBHOOK_ENDPOINT');
if (!is_string($apiKey) || $apiKey === '' || !is_string($endpoint) || $endpoint === '') {
    fwrite(STDERR, "Set MAILCHANNELS_API_KEY and WEBHOOK_ENDPOINT.\n");
    exit(1);
}

$client = new Client(apiKey: $apiKey);

// 1) Enroll a webhook endpoint, alerting after 5 consecutive failed
//    deliveries. Omit failureThreshold to leave failure alerts disabled.
$created = $client->webhooks->create($endpoint, failureThreshold: 5);
echo "Enrolled webhook:\n";
print_r($created->toArray());
if ($created->statusCode === 201) {
    // 201 means the webhook is enrolled but the threshold was not set.
    echo "Failure threshold was not set at enrollment; setting it now.\n";
}

// 2) Change the failure threshold on the enrolled webhook. To disable
//    alerts again, call $client->webhooks->deleteFailureThreshold($endpoint).
$client->webhooks->update($endpoint, failureThreshold: 10);

// 3) List enrolled webhooks and their failure thresholds.
$all = $client->webhooks->list();
echo "\nEnrolled webhooks:\n";
print_r($all->toArray());

// 4) Trigger a validation event to confirm the endpoint round-trips signed
//    notifications. Useful right after enrollment or after deploying changes
//    to your receiver.
$validation = $client->webhooks->validate(requestId: 'example_validation');
echo "\nValidation kicked off:\n";
print_r($validation->toArray());

// 5) Look at recent batches that failed delivery (4xx / 5xx / no_response),
//    then resend the first one if any are found.
$failed = $client->webhooks->batches(
    statuses: [
        WebhookBatchStatus::ClientError,
        WebhookBatchStatus::ServerError,
        WebhookBatchStatus::NoResponse,
    ],
    limit: 50,
);
echo "\nFailed batches:\n";
print_r($failed->toArray());

$batches = $failed->webhookBatches ?? [];
if (count($batches) > 0 && $batches[0]->batchId !== null) {
    $resend = $client->webhooks->resendBatch($batches[0]->batchId);
    echo "\nResend result:\n";
    print_r($resend->toArray());
}
