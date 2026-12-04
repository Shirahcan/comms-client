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

    public function sendTemplate(string $to, string $name, string $language, array $params = [], ?string $buttonUrlSuffix = null, ?string $productRef = null, string $numberRole = 'primary', array $delivery = []): CommsMessage
    {
        return $this->record('template', compact('to', 'name', 'language', 'params', 'buttonUrlSuffix', 'productRef', 'numberRole', 'delivery'));
    }

    public function sendInteractive(string $to, array $interactive, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->record('interactive', compact('to', 'interactive', 'contextId', 'productRef', 'numberRole'));
    }

    public function message(string $id): CommsMessage
    {
        return $this->messages[$id] ?? throw new CommsRequestRejected('not found', 'not_found', 404);
    }

    /** @var array<string, array<string, ?string>> */
    public array $enrolments = [];

    /** The fake's code is always 123456; `failNext()` / `rejectNext()` make the send fail. */
    public function startEnrolment(string $personRef, string $phone, string $templateName, string $language): EnrolmentResult
    {
        if ($this->next !== null) {
            $e = $this->next;
            $this->next = null;

            return new EnrolmentResult('send_failed', $this->enrolment($personRef), $e->errorCode);
        }

        $current = $this->enrolments[$personRef] ?? ['phone' => null, 'consent' => null];
        $this->enrolments[$personRef] = ['pending' => $phone, 'code' => '123456', 'state' => 'code_sent'] + $current;
        $this->sent[] = ['kind' => 'template', 'to' => $phone, 'name' => $templateName, 'language' => $language, 'params' => ['[verification code]'], 'productRef' => "enrolment:{$personRef}", 'numberRole' => 'primary'];

        return new EnrolmentResult('started', $this->enrolment($personRef));
    }

    public function verifyEnrolment(string $personRef, string $code, string $consentText): EnrolmentResult
    {
        $e = $this->enrolments[$personRef] ?? null;
        if ($e === null || ($e['pending'] ?? null) === null) {
            return new EnrolmentResult('no_code', $this->enrolment($personRef));
        }
        if ($code !== $e['code']) {
            return new EnrolmentResult('wrong_code', $this->enrolment($personRef));
        }

        $this->enrolments[$personRef] = ['phone' => $e['pending'], 'pending' => null, 'code' => null, 'state' => 'verified', 'consent' => $consentText];

        return new EnrolmentResult('verified', $this->enrolment($personRef));
    }

    public function stopEnrolment(string $personRef): ?CommsEnrolment
    {
        if (! isset($this->enrolments[$personRef])) {
            return null;
        }
        $this->enrolments[$personRef]['state'] = 'stopped';

        return $this->enrolment($personRef);
    }

    public function enrolment(string $personRef): ?CommsEnrolment
    {
        $e = $this->enrolments[$personRef] ?? null;

        return $e === null ? null : CommsEnrolment::fromArray([
            'person_ref' => $personRef, 'state' => $e['state'], 'phone' => $e['phone'] ?? null,
            'pending_phone' => $e['pending'] ?? null, 'stopped_via' => $e['state'] === 'stopped' ? 'product' : null,
        ]);
    }

    /** @var list<array<string, mixed>> templates submitted, newest last, as the service returns them */
    public array $templates = [];

    public function submitTemplate(array $template): array
    {
        if ($this->next !== null) {
            $e = $this->next;
            $this->next = null;

            throw $e;
        }

        $name = str_starts_with((string) $template['name'], $this->product.'_') ? (string) $template['name'] : $this->product.'_'.$template['name'];
        $row = ['id' => (string) (1000 + count($this->templates)), 'name' => $name, 'language' => (string) $template['language'],
            'category' => (string) $template['category'], 'status' => 'pending', 'rejected_reason' => null, 'submitted' => $template];
        $this->templates[] = $row;

        return array_intersect_key($row, array_flip(['id', 'name', 'language', 'category', 'status']));
    }

    public function templates(): array
    {
        return array_map(fn ($t) => array_diff_key($t, ['submitted' => 1]), array_reverse($this->templates));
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

    /** false plays a real box: the sandbox calls answer null. */
    public bool $sandbox = true;

    /** @var list<array{from: string, text: ?string, button_id: ?string}> Replies sent as a phone. */
    public array $replies = [];

    public function sandboxMessages(string $phone): ?array
    {
        if (! $this->sandbox) {
            return null;
        }
        $digits = ltrim($phone, '+');
        $out = [];
        foreach (array_reverse($this->sent, true) as $i => $s) {
            if (ltrim((string) $s['to'], '+') !== $digits) {
                continue;
            }
            $isCode = str_starts_with((string) ($s['productRef'] ?? ''), 'enrolment:');
            $out[] = ['id' => $i + 1, 'wa_message_id' => 'wamid.fake.'.($i + 1), 'direction' => 'out', 'kind' => $s['kind'],
                'body' => $s['body'] ?? ($isCode ? '[verification code]' : null), 'template_name' => $s['name'] ?? null, 'status' => 'delivered',
                'carried' => ['type' => $s['kind'], 'template' => $s['name'] ?? null,
                    // The fake's code is always 123456 (startEnrolment).
                    'params' => $isCode ? [$this->enrolments[substr((string) $s['productRef'], 11)]['code'] ?? '123456'] : ($s['params'] ?? []),
                    'button_url_suffix' => $s['buttonUrlSuffix'] ?? null]];
        }

        return $out;
    }

    public function sandboxReply(string $from, ?string $text = null, ?string $buttonId = null, ?string $buttonTitle = null, ?string $contextId = null): ?string
    {
        if (! $this->sandbox) {
            return null;
        }
        $this->replies[] = ['from' => $from, 'text' => $text, 'button_id' => $buttonId];

        return 'wamid.fake.in.'.count($this->replies);
    }
}

