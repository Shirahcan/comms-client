<?php

namespace Shirahcan\CommsClient;

/**
 * An event comms-service pushed to this product, already verified and routed to it.
 *
 * Types: `message.received` and `message.status` (payload `message`), and later
 * `template.status`, `enrolment.changed`, `call.incoming`, `call.ended`.
 */
final class CommsEvent
{
    public function __construct(
        public readonly string $event,
        public readonly string $eventId,
        public readonly ?string $occurredAt,
        public readonly array $payload,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            event: (string) ($data['event'] ?? ''),
            eventId: (string) ($data['event_id'] ?? ''),
            occurredAt: $data['occurred_at'] ?? null,
            payload: (array) ($data['payload'] ?? []),
        );
    }

    /** The message a `message.*` event is about, or null for other events. */
    public function message(): ?CommsMessage
    {
        return isset($this->payload['message']) && is_array($this->payload['message'])
            ? CommsMessage::fromArray($this->payload['message'])
            : null;
    }
}
