<?php

namespace Shirahcan\CommsClient;

/**
 * One WhatsApp message as comms-service records it, in or out. The same shape arrives in API
 * answers and in `message.*` events.
 */
final class CommsMessage
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $waMessageId,
        public readonly string $direction,
        public readonly ?string $numberRole,
        public readonly ?string $counterpartNumber,
        public readonly ?string $counterpartBsuid,
        public readonly ?string $counterpartName,
        public readonly string $kind,
        public readonly ?string $body,
        public readonly ?string $replyId,
        public readonly ?string $contextWaMessageId,
        public readonly ?array $media,
        public readonly ?string $templateName,
        public readonly string $status,
        public readonly ?string $statusAt,
        public readonly ?array $error,
        public readonly ?string $productRef,
        public readonly ?string $sentAt,
    ) {}

    public static function fromArray(array $m): self
    {
        $counterpart = (array) ($m['counterpart'] ?? []);

        return new self(
            id: (string) ($m['id'] ?? ''),
            waMessageId: $m['wa_message_id'] ?? null,
            direction: (string) ($m['direction'] ?? ''),
            numberRole: $m['number_role'] ?? null,
            counterpartNumber: $counterpart['number'] ?? null,
            counterpartBsuid: $counterpart['bsuid'] ?? null,
            counterpartName: $counterpart['name'] ?? null,
            kind: (string) ($m['kind'] ?? ''),
            body: $m['body'] ?? null,
            replyId: $m['reply_id'] ?? null,
            contextWaMessageId: $m['context_wa_message_id'] ?? null,
            media: isset($m['media']) && is_array($m['media']) ? $m['media'] : null,
            templateName: $m['template_name'] ?? null,
            status: (string) ($m['status'] ?? ''),
            statusAt: $m['status_at'] ?? null,
            error: isset($m['error']) && is_array($m['error']) ? $m['error'] : null,
            productRef: $m['product_ref'] ?? null,
            sentAt: $m['sent_at'] ?? null,
        );
    }

    public function isInbound(): bool
    {
        return $this->direction === 'in';
    }

    public function failed(): bool
    {
        return $this->status === 'failed';
    }
}
