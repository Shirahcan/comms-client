<?php

namespace Shirahcan\CommsClient;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Shirahcan\CommsClient\Exceptions\CommsRequestRejected;
use Shirahcan\CommsClient\Exceptions\CommsServiceException;
use Shirahcan\CommsClient\Exceptions\CommsServiceUnavailable;
use Shirahcan\CommsClient\Exceptions\CommsUnauthorized;

/**
 * Talks to comms-service over loopback.
 *
 * ⚠ IT HOLDS NO META OR TWILIO CREDENTIAL, AND MUST NEVER LEARN HOW TO. A client that carried its
 * own token "as a fallback" would recreate per-product WhatsApp integrations with no shared record.
 * If the service is unreachable, that is an outage to report ({@see CommsServiceUnavailable}).
 */
class CommsServiceClient implements CommsClient
{
    public function __construct(
        private string $baseUrl,
        private string $trustKey,
        private int $timeout = 15,
        private ?Guzzle $http = null,
    ) {
        $this->http ??= new Guzzle(['base_uri' => rtrim($this->baseUrl, '/').'/', 'timeout' => $this->timeout]);
    }

    public function whoami(): string
    {
        return (string) ($this->request('GET', 'api/v1/whoami')['product'] ?? '');
    }

    public function sendText(string $to, string $body, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->sendMessage([
            'to' => $to, 'kind' => 'text', 'body' => $body,
            'context_id' => $contextId, 'product_ref' => $productRef, 'number_role' => $numberRole,
        ]);
    }

    public function sendTemplate(string $to, string $name, string $language, array $params = [], ?string $buttonUrlSuffix = null, ?string $productRef = null, string $numberRole = 'primary', array $delivery = []): CommsMessage
    {
        return $this->sendMessage([
            'to' => $to, 'kind' => 'template',
            'template' => array_filter([
                'name' => $name,
                'language' => $language,
                'params' => array_values(array_map('strval', $params)),
                'button_url_suffix' => $buttonUrlSuffix,
            ], fn ($v) => $v !== null && $v !== []),
            'product_ref' => $productRef, 'number_role' => $numberRole,
            // Quiet hours and bundling (comms-service 3g): quiet + timezone hold an alert through the product's quiet
            // window; one bundle_key for one number within the bundle window becomes one message.
            'quiet' => isset($delivery['quiet']) ? (bool) $delivery['quiet'] : null,
            'timezone' => $delivery['timezone'] ?? null,
            'bundle_key' => $delivery['bundle_key'] ?? null,
        ]);
    }

    public function sendInteractive(string $to, array $interactive, ?string $contextId = null, ?string $productRef = null, string $numberRole = 'primary'): CommsMessage
    {
        return $this->sendMessage([
            'to' => $to, 'kind' => 'interactive', 'interactive' => $interactive,
            'context_id' => $contextId, 'product_ref' => $productRef, 'number_role' => $numberRole,
        ]);
    }

    public function message(string $id): CommsMessage
    {
        return CommsMessage::fromArray((array) ($this->request('GET', 'api/v1/whatsapp/messages/'.rawurlencode($id))['message'] ?? []));
    }

    public function startEnrolment(string $personRef, string $phone, string $templateName, string $language): EnrolmentResult
    {
        return $this->enrolmentStep('start', [
            'person_ref' => $personRef, 'phone' => $phone,
            'template' => ['name' => $templateName, 'language' => $language],
        ]);
    }

    public function verifyEnrolment(string $personRef, string $code, string $consentText): EnrolmentResult
    {
        return $this->enrolmentStep('verify', ['person_ref' => $personRef, 'code' => $code, 'consent_text' => $consentText]);
    }

    public function stopEnrolment(string $personRef): ?CommsEnrolment
    {
        $data = $this->request('POST', 'api/v1/enrolments/stop', ['person_ref' => $personRef]);

        return is_array($data['enrolment'] ?? null) ? CommsEnrolment::fromArray($data['enrolment']) : null;
    }

    public function enrolment(string $personRef): ?CommsEnrolment
    {
        $data = $this->request('GET', 'api/v1/enrolments/'.rawurlencode($personRef));

        return is_array($data['enrolment'] ?? null) ? CommsEnrolment::fromArray($data['enrolment']) : null;
    }

    /**
     * A sign-up step answers 200 on success and 422/429 with an `outcome` on a refusal the person
     * can act on; those come back as results. Anything else (401, 5xx, validation) still throws.
     */
    public function submitTemplate(array $template): array
    {
        return (array) ($this->request('POST', 'api/v1/whatsapp/templates', $template)['template'] ?? []);
    }

    public function templates(): array
    {
        return array_values((array) ($this->request('GET', 'api/v1/whatsapp/templates')['templates'] ?? []));
    }

    public function sandboxMessages(string $phone): ?array
    {
        try {
            return array_values((array) ($this->request('GET', 'api/v1/sandbox/messages?phone='.rawurlencode($phone))['messages'] ?? []));
        } catch (CommsRequestRejected $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }
    }

    public function sandboxReply(string $from, ?string $text = null, ?string $buttonId = null, ?string $buttonTitle = null, ?string $contextId = null): ?string
    {
        try {
            $data = $this->request('POST', 'api/v1/sandbox/reply', array_filter(
                ['from' => $from, 'text' => $text, 'button_id' => $buttonId, 'button_title' => $buttonTitle, 'context' => $contextId],
                fn ($v) => $v !== null,
            ));
        } catch (CommsRequestRejected $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }

        return isset($data['wa_message_id']) ? (string) $data['wa_message_id'] : null;
    }

        private function enrolmentStep(string $action, array $body): EnrolmentResult
    {
        try {
            return EnrolmentResult::fromArray($this->request('POST', 'api/v1/enrolments/'.$action, $body));
        } catch (CommsServiceException $e) {
            if ($e->outcomeBody !== null && isset($e->outcomeBody['outcome'])) {
                return EnrolmentResult::fromArray($e->outcomeBody);
            }

            throw $e;
        }
    }

    private function sendMessage(array $body): CommsMessage
    {
        $data = $this->request('POST', 'api/v1/whatsapp/messages', array_filter($body, fn ($v) => $v !== null));

        return CommsMessage::fromArray((array) ($data['message'] ?? []));
    }

    private function request(string $method, string $path, array $json = []): array
    {
        $options = [
            'headers' => ['Authorization' => 'Bearer '.$this->trustKey, 'Accept' => 'application/json'],
            'http_errors' => false,
        ];
        if ($json !== []) {
            $options['json'] = $json;
        }

        try {
            $response = $this->http->request($method, $path, $options);
        } catch (ConnectException $e) {
            throw new CommsServiceUnavailable('comms-service is unreachable: '.$e->getMessage(), 'unreachable');
        } catch (GuzzleException $e) {
            throw new CommsServiceUnavailable('comms-service request failed: '.$e->getMessage(), 'transport');
        }

        $data = json_decode((string) $response->getBody(), true);
        $data = is_array($data) ? $data : [];
        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            return $data;
        }

        throw self::errorFor($status, $data);
    }

    /** ONE translation from the service's answers to the typed exceptions. */
    public static function errorFor(int $status, array $data): CommsServiceException
    {
        $code = is_string($data['error'] ?? null) ? $data['error'] : null;
        // On a refused send `message` is the service's record of the attempt, not text.
        $detail = match (true) {
            is_string($data['detail'] ?? null) => $data['detail'],
            is_string($data['message'] ?? null) => $data['message'],
            default => "comms-service answered {$status}",
        };
        $record = is_array($data['message'] ?? null) ? CommsMessage::fromArray($data['message']) : null;

        $body = isset($data['outcome']) ? $data : null;

        return match (true) {
            $status === 401 => new CommsUnauthorized('comms-service refused this product\'s trust key.', $code ?? 'unauthorized', $status),
            $status === 503 || $status === 429 || $status >= 500 => new CommsServiceUnavailable($detail, $code ?? 'unavailable', $status, $record, $body),
            default => new CommsRequestRejected($detail, $code ?? ($status === 422 ? 'invalid' : 'rejected'), $status, $record, $body),
        };
    }
}
