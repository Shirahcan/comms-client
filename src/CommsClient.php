<?php

namespace Shirahcan\CommsClient;

/**
 * What a product may ask comms-service. Type-hint THIS, so tests can bind {@see FakeCommsClient}
 * without touching a socket.
 *
 * Numbers are digits only, with the country code (`15551234567`), as WhatsApp uses them.
 * `$productRef` is the product's own id for what the message is about; it comes back on the record
 * and on every event for that message. `$numberRole` picks which estate number sends
 * ('primary' by default).
 *
 * @throws Exceptions\CommsRequestRejected  change the request (e.g. a template outside the window)
 * @throws Exceptions\CommsServiceUnavailable  retry later
 * @throws Exceptions\CommsUnauthorized  this product's key is wrong
 */
interface CommsClient
{
    /** The product the service resolved from this app's key. Proves the wiring. */
    public function whoami(): string;

    /** Free text. Only inside the 24-hour window that the person's last message opened. */
    public function sendText(string $to, string $body, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage;

    /**
     * An approved template, allowed any time.
     *
     * @param  list<string>  $params  values for {{1}}, {{2}} ... in the template body
     * @param  array{quiet?: bool, timezone?: string, bundle_key?: string}  $delivery  quiet hours (in the person's own
     *         timezone) and bundling, both held by comms-service and configured per product (`comms:set-delivery`)
     */
    public function sendTemplate(string $to, string $name, string $language, array $params = [], ?string $buttonUrlSuffix = null, ?string $productRef = null, string $numberRole = 'primary', array $delivery = []): CommsMessage;

    /** Buttons or a list (Meta's `interactive` object). Inside the window only. */
    public function sendInteractive(string $to, array $interactive, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage;

    /** One of this product's messages by the service's id. */
    public function message(string $id): CommsMessage;

    /**
     * Send a sign-up code to `$phone` with the product's approved authentication template.
     * A refusal on the merits (throttled, undeliverable) comes back as an outcome, not an exception.
     */
    public function startEnrolment(string $personRef, string $phone, string $templateName, string $language): EnrolmentResult;

    /** Check the typed code; `$consentText` is the exact wording the person agreed to (CASL). */
    public function verifyEnrolment(string $personRef, string $code, string $consentText): EnrolmentResult;

    /** The person turned WhatsApp off in the product. Idempotent. */
    public function stopEnrolment(string $personRef): ?CommsEnrolment;

    /** The person's sign-up, or null when they never started one. */
    public function enrolment(string $personRef): ?CommsEnrolment;

    /**
     * Submit a WhatsApp template for Meta's review. `$template` is the service's shape: name, category
     * (utility|authentication), language, body with {{1}}..{{n}}, examples (one per placeholder), and
     * optionally button {text, url, example}. The service adds the product prefix to the name.
     * Meta's verdict arrives later as a `template.status` event.
     *
     * @return array{id: string, name: string, language: string, category: string, status: string}
     *
     * @throws Exceptions\CommsRequestRejected `invalid` (what to fix is in the message) or Meta's reason
     */
    public function submitTemplate(array $template): array;

    /**
     * This product's templates as Meta holds them.
     *
     * @return list<array{id: string, name: string, language: string, category: ?string, status: string, rejected_reason: ?string}>
     */
    public function templates(): array;

    /**
     * The TEST box's WhatsApp, as a phone sees it (0.4.0; comms-service sandbox, Portify plan whatsapp-and-calls Sb):
     * this product's messages to and from one number, newest first, each with `carried` (what the send held, a code's
     * digits included). Null on a real box, where the sandbox does not exist (the service answers 404).
     *
     * @return list<array<string, mixed>>|null
     */
    public function sandboxMessages(string $phone): ?array;

    /**
     * Answer as that phone on the test box: a typed reply, or a tapped button (`$buttonId`). It enters through the real
     * inbound path, so STOP ends an enrolment. Returns the reply's message id; null on a real box.
     */
    public function sandboxReply(string $from, ?string $text = null, ?string $buttonId = null, ?string $buttonTitle = null, ?string $contextId = null): ?string;
}

