<?php

namespace Shirahcan\CommsClient;

use Shirahcan\CommsClient\Exceptions\CommsRequestRejected;
use Shirahcan\CommsClient\Exceptions\CommsServiceException;
use Shirahcan\CommsClient\Exceptions\CommsServiceUnavailable;

/**
 * An in-memory comms-service for product tests. Records every send; can be told to refuse the
 * next one the way the service would (`rejectNext('window_closed')`, `failNext()`).
 */
final class FakeCommsClient implements CommsClient
{
    /** @var list<array<string, mixed>> */
    public array $sent = [];

    /** @var array<string, CommsMessage> */
    private array $messages = [];

    private ?CommsServiceException $next = null;

    public function __construct(private string $product = 'portify') {}

    public function rejectNext(string $reason = 'window_closed'): void
    {
        $this->next = new CommsRequestRejected("fake refusal ({$reason})", $reason, 422);
    }

    public function failNext(string $reason = 'unavailable'): void
    {
        $this->next = new CommsServiceUnavailable("fake outage ({$reason})", $reason, 503);
    }

    public function whoami(): string
    {
        return $this->product;
    }

    public function sendText(string $to, string $body, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->record('text', compact('to', 'body', 'contextId', 'productRef', 'numberRole'));
    }

    public function sendTemplate(string $to, string $name, string $language, array $params = [], ?string $buttonUrlSuffix = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->record('template', compact('to', 'name', 'language', 'params', 'buttonUrlSuffix', 'productRef', 'numberRole'));
    }

    public function sendInteractive(string $to, array $interactive, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->record('interactive', compact('to', 'interactive', 'contextId', 'productRef', 'numberRole'));
    }

    public function message(string $id): CommsMessage
    {
        return $this->messages[$id] ?? throw new CommsRequestRejected('not found', 'not_found', 404);
    }

    /** @return list<array<string, mixed>> the sends of one kind */
    public function sentOf(string $kind): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['kind'] === $kind));
    }

    private function record(string $kind, array $args): CommsMessage
    {
        if ($this->next !== null) {
            $e = $this->next;
            $this->next = null;

            throw $e;
        }

        $id = bin2hex(random_bytes(8));
        $message = CommsMessage::fromArray([
            'id' => $id,
            'wa_message_id' => 'wamid.fake.'.$id,
            'direction' => 'out',
            'number_role' => $args['numberRole'],
            'counterpart' => ['number' => $args['to']],
            'kind' => $kind,
            'body' => $args['body'] ?? (isset($args['params']) ? implode(' | ', $args['params']) : null),
            'template_name' => $args['name'] ?? null,
            'context_wa_message_id' => $args['contextId'] ?? null,
            'status' => 'accepted',
            'product_ref' => $args['productRef'],
        ]);

        $this->messages[$id] = $message;
        $this->sent[] = ['kind' => $kind, 'id' => $id] + $args;

        return $message;
    }
}
