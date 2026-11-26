<?php

namespace Shirahcan\CommsClient;

/**
 * The answer to a sign-up step. `outcome` is a stable word the product maps to its own copy:
 * started, throttled, send_failed, verified, wrong_code, expired, locked, no_code.
 * `error` is the send refusal reason when `outcome` is send_failed (e.g. undeliverable).
 */
final class EnrolmentResult
{
    public function __construct(
        public readonly string $outcome,
        public readonly ?CommsEnrolment $enrolment,
        public readonly ?string $error = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            outcome: (string) ($data['outcome'] ?? ''),
            enrolment: is_array($data['enrolment'] ?? null) ? CommsEnrolment::fromArray($data['enrolment']) : null,
            error: is_string($data['error'] ?? null) ? $data['error'] : null,
        );
    }

    public function ok(): bool
    {
        return in_array($this->outcome, ['started', 'verified'], true);
    }
}
