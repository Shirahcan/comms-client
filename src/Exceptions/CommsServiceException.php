<?php

namespace Shirahcan\CommsClient\Exceptions;

use RuntimeException;
use Shirahcan\CommsClient\CommsMessage;

/**
 * Base for every comms-service failure. Each subclass is a different REMEDY, which is why they are
 * separate types: an outage or a rate limit is retried, a refusal needs the request changed (a
 * template instead of free text, a different number), an unauthorized call is a deployment mistake.
 *
 * `$errorCode` is the service's stable reason (window_closed, template_unavailable, undeliverable,
 * not_configured, rejected, rate_limited, unavailable). `$message` is the service's record of the
 * attempt when it made one, so the product can link the refusal to what it tried to send.
 */
class CommsServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly int $status = 0,
        public readonly ?CommsMessage $record = null,
        /** The service's whole answer, for steps that report an `outcome` on refusal. */
        public readonly ?array $outcomeBody = null,
    ) {
        parent::__construct($message);
    }
}
