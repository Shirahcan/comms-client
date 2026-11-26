<?php

namespace Shirahcan\CommsClient;

/**
 * One person's WhatsApp sign-up as comms-service holds it. `state`: not_set_up, code_sent,
 * verified, stopped. Never carries the code.
 */
final class CommsEnrolment
{
    public function __construct(
        public readonly string $personRef,
        public readonly string $state,
        public readonly ?string $phone,
        public readonly ?string $pendingPhone,
        public readonly ?string $verifiedAt,
        public readonly ?string $consentAt,
        public readonly ?string $stoppedAt,
        public readonly ?string $stoppedVia,
        public readonly ?string $codeSentAt,
        public readonly ?string $codeExpiresAt,
    ) {}

    public static function fromArray(array $e): self
    {
        return new self(
            personRef: (string) ($e['person_ref'] ?? ''),
            state: (string) ($e['state'] ?? 'not_set_up'),
            phone: $e['phone'] ?? null,
            pendingPhone: $e['pending_phone'] ?? null,
            verifiedAt: $e['verified_at'] ?? null,
            consentAt: $e['consent_at'] ?? null,
            stoppedAt: $e['stopped_at'] ?? null,
            stoppedVia: $e['stopped_via'] ?? null,
            codeSentAt: $e['code_sent_at'] ?? null,
            codeExpiresAt: $e['code_expires_at'] ?? null,
        );
    }

    public function isActive(): bool
    {
        return $this->state === 'verified';
    }
}
