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
     */
    public function sendTemplate(string $to, string $name, string $language, array $params = [], ?string $buttonUrlSuffix = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage;

    /** Buttons or a list (Meta's `interactive` object). Inside the window only. */
    public function sendInteractive(string $to, array $interactive, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage;

    /** One of this product's messages by the service's id. */
    public function message(string $id): CommsMessage;
}
