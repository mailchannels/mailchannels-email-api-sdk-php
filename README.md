# MailChannels PHP SDK

[![Build Status](https://img.shields.io/bitbucket/pipelines/mailchannels/mailchannels-email-api-sdk-php/main.svg)](https://bitbucket.org/mailchannels/mailchannels-email-api-sdk-php/pipelines)
[![Latest Version](https://img.shields.io/packagist/v/mailchannels/mailchannels-php.svg)](https://packagist.org/packages/mailchannels/mailchannels-php)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-max-brightgreen.svg)](https://phpstan.org/)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](https://opensource.org/licenses/MIT)

> Built and tested against Email API 1.10.0 (base path `/tx/v1`, spec at
> [docs.mailchannels.com/email-api.yaml](https://docs.mailchannels.com/email-api.yaml)).

`mailchannels/mailchannels-php` is the official PHP SDK for the
[MailChannels Email API](https://docs.mailchannels.com/email-api). It is a
hand-written client built around the
[PHP-FIG](https://www.php-fig.org/) standards: it depends only on PSR
interfaces and discovers concrete implementations at runtime, so it works with
**Guzzle**, **Symfony HTTP Client**, or any other PSR-18 client you already
have in your project.

The SDK covers the full Email API surface: transactional sending, server-side
queued sending (`/send-async`), MailChannels-hosted DKIM, sub-account
provisioning, suppressions, metrics, webhook enrollment, and RFC 9421
signature verification.

## Quickstarts and integrations

- [Official PHP quickstart](https://docs.mailchannels.com/email-api/php/quickstart)
- [Composer package on Packagist](https://packagist.org/packages/mailchannels/mailchannels-php)
- [Laravel Mail guide](https://docs.mailchannels.com/email-api/laravel)
- [Symfony Mailer guide](https://docs.mailchannels.com/email-api/symfony)

## Standards alignment

| Standard | Where used                                                                    |
| -------- | ----------------------------------------------------------------------------- |
| PER-CS   | Code style and formatting (extends PSR-1, supersedes PSR-12).                 |
| PSR-3    | Pass any `Psr\Log\LoggerInterface` to the client for structured request logs. |
| PSR-7    | All wire-level requests and responses are PSR-7 messages.                     |
| PSR-17   | Request / stream factories injected via the client constructor.               |
| PSR-18   | The HTTP transport is a PSR-18 `ClientInterface`.                             |

## Install

```bash
composer require mailchannels/mailchannels-php
```

You also need a PSR-18 client and PSR-17 factories. **Install exactly one** of
the options below — installing both can confuse the auto-discovery
mechanism and lead to surprising routing of HTTP traffic (the SDK will log
a warning if both are present):

```bash
# Option A — Guzzle (most popular; PSR-18 client + PSR-17 factories in one package)
composer require guzzlehttp/guzzle

# Option B — Symfony HTTP Client + Nyholm PSR-7
composer require symfony/http-client nyholm/psr7
```

[`php-http/discovery`](https://packagist.org/packages/php-http/discovery) is bundled, so
once one implementation is installed the SDK finds it automatically without
extra wiring. If you genuinely need both libraries in the same project for
unrelated reasons, pass the PSR-18 client you want the SDK to use
explicitly — see [Custom HTTP client](#custom-http-client) below.

## Authentication

Pass the API key as a constructor argument or set the environment variable
`MAILCHANNELS_API_KEY`. The base URL defaults to
`https://api.mailchannels.net/tx/v1`; override with `MAILCHANNELS_API_URL` or
the `baseUrl` constructor argument.

```php
use MailChannels\Client;

$client = new Client(apiKey: '...');
```

For multi-tenant services, create one client per credential:

```php
$parent = new Client(apiKey: getenv('PARENT_API_KEY'));
$tenant = new Client(apiKey: getenv('TENANT_API_KEY'));
```

## Send your first email

```php
use MailChannels\Client;

$client = new Client(apiKey: 'mc-...');

$response = $client->emails->queue([
    'from'    => ['email' => 'sender@example.com', 'name' => 'Priya Patel'],
    'to'      => 'recipient@example.net',
    'subject' => 'Welcome to MailChannels',
    'text'    => 'Plain-text body.',
    'html'    => '<p>HTML body.</p>',
]);

echo "Queued at {$response->queuedAt}, request_id={$response->requestId()}\n";
```

`queue()` posts to `/send-async`, the recommended path for production
traffic. The API acknowledges with a queue receipt — a `request_id` and
`queued_at` timestamp — without waiting for SMTP handoff, so client
latency stays low. Per-message delivery status arrives later via
[webhooks](#verifying-inbound-webhooks); the `request_id` ties webhook
events back to this call.

`$response` is a `MailChannels\Response\QueuedSendResponse` — typed
properties layered on top of array access and the inherited HTTP
metadata:

```php
$response->queuedAt;       // typed ?string (ISO 8601)
$response->statusCode;     // 202
$response->requestId();    // body's request_id, falling back to X-Request-ID
$response->headers;        // all response headers
$response['queued_at'];    // array access still works
```

### Strongly-typed payloads

When you want explicit validation in your codebase, build an `EmailParams`
object. The constructors of `EmailParams` and `Personalization` take many
optional fields — **always use named arguments** rather than positional ones,
both for readability and so that future spec additions don't shift positions:

```php
use MailChannels\Message\{EmailAddress, EmailParams, Personalization, Content, Attachment};

$params = new EmailParams(
    from: new EmailAddress('sender@example.com', 'Priya Patel'),
    subject: 'Receipt #4218',
    personalizations: [
        new Personalization(to: ['recipient@example.net']),
    ],
    content: [Content::html('<p>Thanks for your order.</p>')],
    attachments: [Attachment::fromBytes(
        (string) file_get_contents('/tmp/receipt.pdf'),
        'receipt.pdf',
        'application/pdf',
    )],
    transactional: true,
);

$client->emails->queue($params);
```

`EmailAddress`, `Content`, `Personalization`, `Attachment`, and `EmailParams`
all validate at construction. Reserved headers (`From`, `To`, `Subject`,
`Reply-To`, etc.) raise `MailChannels\Exception\ValidationException` rather
than silently overriding the structured fields.

### Synchronous send (`/send`)

Use `send()` when you need per-personalization results in the HTTP
response (for example to log the message id for each recipient
immediately), or for dry-runs that return rendered RFC822 bodies:

```php
$response = $client->emails->send($params);

foreach ($response->results ?? [] as $result) {
    echo $result->messageId, ' (', $result->status, ")\n";
}

// Dry-run: returns rendered messages instead of sending.
$preview = $client->emails->send($params, dryRun: true);
foreach ($preview->dryRunData ?? [] as $rendered) {
    echo $rendered, "\n";
}
```

Both `queue()` and `send()` are **server-side** operations — the HTTP
call itself is still synchronous. For client-side parallelism, use
your PSR-18 client's pool features (e.g. Guzzle's `pool()`).

## Errors

Every API failure raises a typed exception in the
`MailChannels\Exception` namespace:

| HTTP status | Exception                                              |
| ----------- | ------------------------------------------------------ |
| 401         | `MailChannels\Exception\AuthenticationException`       |
| 403         | `MailChannels\Exception\ForbiddenException`            |
| 404         | `MailChannels\Exception\NotFoundException`             |
| 409         | `MailChannels\Exception\ConflictException`             |
| 413         | `MailChannels\Exception\PayloadTooLargeException`      |
| 429         | `MailChannels\Exception\RateLimitException`            |
| 4xx other   | `MailChannels\Exception\InvalidRequestException`       |
| 502         | `MailChannels\Exception\BadGatewayException`           |
| 5xx other   | `MailChannels\Exception\ServerException`               |
| Transport   | `MailChannels\Exception\TransportException`            |
| SDK config  | `MailChannels\Exception\ConfigurationException`        |
| Validation  | `MailChannels\Exception\ValidationException`           |

All extend `MailChannels\Exception\MailChannelsException` (which extends
`RuntimeException`). On `RateLimitException`, `$e->getRetryAfter()` carries
the `Retry-After` header verbatim. `$e->getRequestId()` is set automatically
from any of the documented request-id headers.

The SDK does **not** retry by default. If you need retries, wrap the call —
PSR-18 clients like Guzzle let you compose retry middleware externally.

## Other resources

```php
// Sub-accounts (multi-tenant sending). `companyName` is required.
// Handles are optional — if omitted, MailChannels assigns one. When
// provided, handles must contain only lowercase letters and digits.
$client->subAccounts->create(companyName: 'ACME', handle: 'tenant42');
$client->subAccounts->limits->set('tenant42', sends: 50000);
$client->subAccounts->apiKeys->create('tenant42');
// Disable a key without deleting it; enabled: true turns it back on.
$client->subAccounts->apiKeys->update('tenant42', $keyId, enabled: false);
$client->subAccounts->retrieveUsage('tenant42');

// MailChannels-hosted DKIM
use MailChannels\Enum\DkimAlgorithm;
$client->dkim->create('example.com', selector: 'mc1', algorithm: DkimAlgorithm::Rsa);
$client->dkim->rotate('example.com', 'mc1', 'mc2');

// Custom tracking domains (branded click/open/unsubscribe links)
use MailChannels\Enum\CustomTrackingScope;
$client->customTrackingDomains->create(name: 'newsletter-clicks', hostname: 'click.example.com', scope: CustomTrackingScope::Click);
$client->customTrackingDomains->list(scope: CustomTrackingScope::Click);

// Domain checks (DKIM/SPF/Lockdown)
$client->checkDomain->check('example.com');

// Metrics
use MailChannels\Enum\MetricsInterval;
$client->metrics->engagement(
    startTime: '2026-05-01T00:00:00Z',
    endTime: '2026-05-08T00:00:00Z',
    interval: MetricsInterval::Day,
);

// Suppressions
$client->suppressions->list();
$client->suppressions->create([
    [
        'recipient' => 'bouncer@example.com',
        'suppression_types' => ['transactional', 'non-transactional'],
        'notes' => 'Hard-bounced 2026-05-14',
    ],
]);

// Account usage
$client->usage->retrieve();

// Webhooks
$endpoint = 'https://your-app.example.com/hooks/mailchannels';
// Alert after 5 consecutive failed deliveries; omit failureThreshold for no alerts.
// A 201 status means the webhook was enrolled but the threshold was not set.
$created = $client->webhooks->create($endpoint, failureThreshold: 5);
if ($created->statusCode === 201) {
    $client->webhooks->update($endpoint, failureThreshold: 5);
}
$client->webhooks->update($endpoint, failureThreshold: 10);
$client->webhooks->deleteFailureThreshold($endpoint);
$client->webhooks->validate();
```

## Verifying inbound webhooks

MailChannels signs webhook deliveries with Ed25519 per RFC 9421. The SDK
includes parser helpers; Ed25519 verification itself is delegated to your
preferred crypto library so we don't pull in another dependency:

```php
use MailChannels\Webhook\Verifier;

$bodyBytes = file_get_contents('php://input');
$headers   = getallheaders();

// 1. Check the SHA-256 digest matches the raw body.
if (!Verifier::verifyContentDigest($headers, $bodyBytes)) {
    http_response_code(400);
    return;
}

// 2. Parse the Signature-Input header.
$params = Verifier::parseSignatureInput($headers['Signature-Input']);

// 3. Check the signature is fresh.
if (!Verifier::signatureIsFresh($params)) {
    http_response_code(400);
    return;
}

// 4. Verify the signature itself (left to your crypto library, e.g. libsodium).
$publicKey = $client->webhooks->publicKey($params->keyId)->get('key');
$publicKey = str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n", "\r", " "], '', $publicKey);
$publicKey = substr($publicKey, strlen("MCowBQYDK2VwAyEA"));
$signature = base64_decode(/* extract from Signature header */);
$signedBase = /* RFC 9421 signature base from $params->coveredComponents */;

if (!sodium_crypto_sign_verify_detached($signature, $signedBase, base64_decode($publicKey))) {
    http_response_code(400);
    return;
}
```

See [`examples/webhook-verify.php`](examples/webhook-verify.php) for a
runnable starting point.

## Custom HTTP client

If you want to inject a specific PSR-18 client (for routing through a proxy,
adding middleware, etc.), pass it explicitly. The SDK does **not** apply its
own timeouts or retries — PSR-18 has no portable API for either, so they must
be configured on the underlying client (Guzzle's `timeout`, Symfony's
`max_duration`, etc.):

```php
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use MailChannels\Client;

$factory = new HttpFactory();
$client = new Client(
    apiKey:         'mc-...',
    httpClient:     new GuzzleClient(['timeout' => 10, 'http_errors' => false]),
    requestFactory: $factory,
    streamFactory:  $factory,
);
```

## Logging

Pass any `Psr\Log\LoggerInterface` to receive structured logs for requests,
resource actions, and errors:

```php
use Monolog\Logger;

$logger = new Logger('mailchannels');
$client = new Client(apiKey: 'mc-...', logger: $logger);
```

The SDK never logs API keys or request bodies.

## Further reading

- [`docs/API_COVERAGE.md`](docs/API_COVERAGE.md) — full route map.
- [`docs/ADVANCED.md`](docs/ADVANCED.md) — version/user-agent, client
  reuse, multi-tenancy, custom HTTP transports, PSR-3 logging, the
  PSR-18 discovery warning, error-handling reference, and low-level
  webhook helpers.
- [`docs/DKIM.md`](docs/DKIM.md) — hosted vs customer-managed DKIM keys,
  key lifecycle, and a Cloudflare DNS publication recipe.
- [`docs/CUSTOM_TRACKING.md`](docs/CUSTOM_TRACKING.md) — registering
  branded click/open/unsubscribe tracking domains and the CNAME/TXT DNS
  verification flow.
- [`examples/`](examples/) — runnable scripts for each endpoint group.

## Using with Symfony Mailer

### Installation

Install the package with Composer:
```bash
composer require mailchannels/mailchannels-php
```

This integration requires `symfony/mailer`. Most
Symfony applications already have it; if not, install it:
```bash
composer require symfony/mailer
```

If you don't have a PSR-18 http client or PSR-17 factories installed, install them:

For more information, see the [Install section](#install)
```bash
composer require symfony/http-client nyholm/psr7
```

Add the service to your `config/services.yaml`:
```yaml
services:
    MailChannels\Plugins\Symfony\Transport\MailChannelsTransportFactory:
        tags: ['mailer.transport_factory']
```

Set in your environment or in your `.env` file:
```bash
MAILER_DSN=mailchannels+api://${MAILCHANNELS_API_KEY}@default
```

### Sending Mail
The delivery envelope controls all API recipients, including Cc and Bcc. When you override
recipients (for example, to route test mail to a sandbox), excluded MIME-header recipients are
not sent. Cc/Bcc roles are matched by mailbox value, not by `Address` object identity.
A recipient classified as Bcc is never promoted to a visible To address. The API model requires
at least one To recipient, so a Cc/Bcc-only envelope raises a transport exception before sending.

Send mail using Symfony's `MailerInterface`:
```php
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class YourService
{
    private MailerInterface $mailer;

    public function __construct(MailerInterface $mailer)
    {
        $this->mailer = $mailer;
    }

    public function sendEmail(): void
    {
        $email = (new Email())
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->subject('Welcome to MailChannels')
            ->text('Plain-text body.')
            ->html('<p>HTML body.</p>');

        $this->mailer->send($email);
    }
}
```

### Additional Arguments

Additional arguments can be passed as headers in the `Email` object.
These headers will NOT be included in the final email sent to the recipient.

For example, to set the `transactional` flag:

```php
$email = (new Email())
  ->from('sender@example.com')
  ->to('recipient@example.com')
  ->subject('Welcome to MailChannels')
  ->text('Plain-text body.')
  ->html('<p>HTML body.</p>');

$email->getHeaders()->addTextHeader('x-mailchannels-transactional', 'true');
```

NOTE: The MailChannels API will reject messages that have a `DKIM-Signature`
header set, as the signature will not be accurate to the message being sent.
To sign messages with DKIM, use the `x-mailchannels-dkim-*` headers to have
MailChannels sign the message on your behalf.

#### List of supported headers:

These each correspond to an argument in the Email API's `send` endpoint.
See the [Send Endpoint API Specification](https://docs.mailchannels.com/api-reference/send/send-an-email) for details.

The sole exception is `x-mailchannels-send-async`, which determines if the message is queued or sent immediately.
(This is equivalent to calling `queue()` or `send()` in the SDK. Messages are queued by default.)

| Header                               | Description                                                              |
|--------------------------------------|--------------------------------------------------------------------------|
| x-mailchannels-send-async            | Send message asynchronously                                              |
| x-mailchannels-click-tracking-enable | Enable click tracking                                                    |
| x-mailchannels-click-tracking-domain | Domain for click tracking links to use                                   |
| x-mailchannels-open-tracking-enable  | Enable open tracking                                                     |
| x-mailchannels-open-tracking-domain  | Domain for open tracking links to use                                    |
| x-mailchannels-unsubscribe-domain    | Domain for unsubscribe links to use                                      |
| x-mailchannels-transactional         | Whether the mail is transactional or non-transactional (marketing, etc.) |
| x-mailchannels-dkim-domain           | The domain to use for DKIM signing                                       |
| x-mailchannels-dkim-selector         | The selector to use for DKIM signing                                     |
| x-mailchannels-dkim-private-key      | The private key to use for DKIM signing                                  |
| x-mailchannels-campaign-id           | The campaign that this message is a part of                              |

### Webhooks

#### Installation

The webhooks integration requires the following additional packages to be installed:

```bash
composer require symfony/webhook symfony/remote-event ext-sodium
```

NOTE: Requires symfony/webhook version 7.2 or higher, as earlier versions to not support batched webhook processing.

Add the service to your `config/services.yaml`:
```yaml
services:
  MailChannels\Plugins\Symfony\Webhook\MailChannelsRequestParser: ~
```

Add the webhook to your `config/webhooks.yaml`:
```yaml
framework:
  webhook:
    routing:
      mailchannels:
        service: MailChannels\Plugins\Symfony\Webhook\MailChannelsRequestParser
```

You will now have a webhook route available at `/webhook/mailchannels`.

#### Consuming RemoteEvents

When a webhook is received, it will automatically be parsed into a `Symfony\Component\RemoteEvent\RemoteEvent` object and passed to your controller.

```php
#[AsRemoteEventConsumer('mailchannels')]  // must match routing name
final class MailChannelsWebhookConsumer implements ConsumerInterface {
}
```

For more information on consuming RemoteEvents, see the [Symfony Webhook documentation](https://symfony.com/doc/current/webhook.html#consuming-the-remoteevent).

Note that we add one extra RemoteEvent type -- `MailChannels\Plugins\Symfony\RemoteEvent\TestEvent`.

This will be sent when you send a test webhook from the MailChannels dashboard or API.
You can use this to verify that your webhook endpoint is working correctly.

## Using with Laravel

This package includes support for Laravel's `Mail` feature via a custom transport.
It relies on `illuminate/mail`, which every Laravel application already has via
`laravel/framework` — no extra install needed.

### Installation

Go to your Laravel project and run the following command to install the package with Composer:
```bash
composer require mailchannels/mailchannels-php
```

If you don't have a PSR-18 http client or PSR-17 factories installed, install them:

For more information, see the [Install section](#install)
```bash
composer require symfony/http-client nyholm/psr7
```

Then add mailchannels to your `mailers` list in `config/mail.php` :
```php
'mailers' => [
    'mailchannels' => [
        'transport' => 'mailchannels',
    ]
]
```

And add mailchannels to your `services` list in `config/services.php` :
```php
return [
    'mailchannels' => [
        'api_key' => env('MAILCHANNELS_API_KEY'),
    ]
]
```

Finally, set the `MAIL_MAILER` environment variable to `mailchannels` and set your `MAILCHANNELS_API_KEY` environment variable to your MailChannels API key.

Set in your environment or in your `.env` file:
```bash
MAIL_MAILER=mailchannels
MAILCHANNELS_API_KEY=your-api-key-here
```

### Sending Mail

Send mail using Laravel's `Mail` facade:
```php
use Illuminate\Support\Facades\Mail;
Mail::to('recipient@example.com')->send(new \App\Mail\YourMailable());
```

### Additional Arguments

Additional arguments can be passed as headers in the `Mailable` object.
These headers will NOT be included in the final email sent to the recipient.

```php
class YourMailable extends Mailable
{
    // ...
    public function headers(): Headers
    {
        return new Headers(
            text: ['x-mailchannels-open-tracking-enable' => "true"]
        );
    }
}
```

For a full list of supported headers, see the [Symfony Mailer section](#list-of-supported-headers).


## Using with an AI agent

This repository ships a complete agent skill at
[`.agents/skills/mailchannels-php/`](.agents/skills/mailchannels-php/).
It teaches an AI coding agent how to use the `mailchannels/mailchannels-php`
package correctly by breaking the documentation down into focused
per-topic files with a decision tree so the agent loads only the
parts the task actually needs.

Layout:

```
.agents/skills/mailchannels-php/
├── SKILL.md              # entry point: scope, decision tree, conventions
└── resources/            # focused recipes (sending, attachments, webhooks, …)
```

Every file is plain Markdown. The skill works with any agent that can be
pointed at a directory of context files — Claude Code, Cursor, Codex CLI,
Aider, Continue, and similar tools all consume it without modification.

### Install

The skill ships inside the `mailchannels/mailchannels-php` Composer package.
Once the SDK is installed in your project, copy the skill directory wherever
your agent looks for skills, rules, or context files:

```bash
composer require mailchannels/mailchannels-php

# Replace the destination with your agent's path:
mkdir -p <your-agent-skills-dir>
cp -r vendor/mailchannels/mailchannels-php/.agents/skills/mailchannels-php <your-agent-skills-dir>/
```

Re-run the copy after upgrading the SDK so the skill stays in step with the
installed version:

```bash
composer update mailchannels/mailchannels-php
cp -r vendor/mailchannels/mailchannels-php/.agents/skills/mailchannels-php <your-agent-skills-dir>/
```

Common destinations:

| Agent | Where to put it |
| --- | --- |
| Claude Code | `.claude/skills/` (project) or `~/.claude/skills/` (user) |
| Cursor | `.cursor/rules/` (or attach files inline with `@`) |
| Codex CLI | referenced from the project's `AGENTS.md` |
| Aider | referenced from the conventions file in `.aider.conf.yml` |
| Continue | registered as a custom context provider |

If your tool isn't listed, look for the equivalent of "skill", "rule",
"context bundle", or "conventions file" — any mechanism that lets the agent
read a directory of Markdown will work.

## Development

```bash
composer install
composer test          # PHPUnit (unit + integration)
composer phpstan       # static analysis
composer format        # format PHP with Pint's PER preset
composer format:check  # verify PHP formatting
```

## License

MIT. See [`LICENSE`](LICENSE).
