# comms-client

Thin client for the estate's **comms-service** (WhatsApp through Meta, masked calls through Twilio).
Products install it and talk to the service over loopback with their own trust key. It holds no Meta
or Twilio credential, by design.

## Install (in a product)

```bash
composer require shirahcan/comms-client
```

`.env` (values come from the service, never invented here):

| Name | From |
|---|---|
| `COMMS_SERVICE_URL` | default `http://127.0.0.1:8012` |
| `COMMS_SERVICE_TRUST_KEY` | `php artisan comms:issue-key <product>` on comms-service |
| `COMMS_SERVICE_CALLBACK_SECRET` | `php artisan comms:set-callback <product> <url>` on comms-service |

## Send

```php
$message = app(CommsClient::class)->sendTemplate('15551234567', 'portify_new_message', 'en', ['Study Permit'], 'l/abc');
```

Exceptions name the remedy: `CommsRequestRejected` (change the request, e.g. `window_closed` means
send a template), `CommsServiceUnavailable` (retry later), `CommsUnauthorized` (fix the key).
A refusal carries the service's record of the attempt (`$e->record`).

## Receive

```php
// routes/api.php, outside auth middleware: the signature is the authentication.
CommsKit::callbackRoute('webhooks/comms-service', 'webhooks.comms-service');
```

Listen for `Shirahcan\CommsClient\Laravel\Events\CommsEventReceived`. Events: `message.received`,
`message.status` (later `template.status`, `enrolment.changed`, `call.*`). Redeliveries are dropped;
a listener that throws makes the service retry.

## Tests

Bind `FakeCommsClient` for `CommsClient`.
