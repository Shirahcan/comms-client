<?php

namespace Shirahcan\CommsClient\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\CommsClient\Laravel\Events\CallbackReceiver;
use Shirahcan\CommsClient\Laravel\Events\CommsEventReceived;
use Shirahcan\CommsClient\WebhookSignature;

class CallbackReceiverTest extends TestCase
{
    private string $secret;

    /** @var array<string, true> */
    private array $seen = [];

    /** @var list<object> */
    private array $dispatched = [];

    /** @var list<\Throwable> */
    private array $reported = [];

    private bool $failDispatch = false;

    protected function setUp(): void
    {
        $this->secret = base64_encode(random_bytes(32));
    }

    private function receiver(?string $secret = null): CallbackReceiver
    {
        return new CallbackReceiver(
            $secret ?? $this->secret,
            function (string $id) {
                if (isset($this->seen[$id])) {
                    return false;
                }
                $this->seen[$id] = true;

                return true;
            },
            function (string $id) {
                unset($this->seen[$id]);
            },
            function (object $e) {
                if ($this->failDispatch) {
                    throw new \RuntimeException('product broke');
                }
                $this->dispatched[] = $e;
            },
            function (\Throwable $e) {
                $this->reported[] = $e;
            },
        );
    }

    private function body(string $id = 'e1'): string
    {
        return json_encode(['event' => 'message.received', 'event_id' => $id, 'occurred_at' => '2026-11-27T10:00:00Z', 'payload' => [
            'message' => ['id' => 'u1', 'direction' => 'in', 'kind' => 'text', 'body' => 'Hello', 'counterpart' => ['number' => '15551234567'], 'status' => 'received'],
        ]]);
    }

    public function test_a_signed_event_is_dispatched_with_its_message(): void
    {
        $body = $this->body();
        $ts = (string) time();

        $this->assertSame([200, 'Received'], $this->receiver()->receive($body, WebhookSignature::sign($body, $ts, $this->secret), $ts));

        $this->assertInstanceOf(CommsEventReceived::class, $this->dispatched[0]);
        $message = $this->dispatched[0]->event->message();
        $this->assertSame(['Hello', '15551234567', true], [$message->body, $message->counterpartNumber, $message->isInbound()]);
    }

    public function test_bad_signature_stale_timestamp_and_unset_secret_are_refused(): void
    {
        $body = $this->body();
        $ts = (string) time();
        $stale = (string) (time() - 600);

        $this->assertSame(401, $this->receiver()->receive($body, 'nope', $ts)[0]);
        $this->assertSame(401, $this->receiver()->receive($body, WebhookSignature::sign($body, $stale, $this->secret), $stale)[0]);
        $this->assertSame(401, $this->receiver('')->receive($body, WebhookSignature::sign($body, $ts, $this->secret), $ts)[0]);
        $this->assertSame([], $this->dispatched);
        $this->assertCount(3, $this->reported);
    }

    public function test_a_redelivery_is_not_run_twice(): void
    {
        $body = $this->body();
        $ts = (string) time();
        $sig = WebhookSignature::sign($body, $ts, $this->secret);

        $this->receiver()->receive($body, $sig, $ts);
        $this->assertSame([200, 'Already received'], $this->receiver()->receive($body, $sig, $ts));
        $this->assertCount(1, $this->dispatched);
    }

    public function test_a_product_failure_is_500_and_the_retry_runs_it(): void
    {
        $body = $this->body();
        $ts = (string) time();
        $sig = WebhookSignature::sign($body, $ts, $this->secret);

        $this->failDispatch = true;
        $this->assertSame(500, $this->receiver()->receive($body, $sig, $ts)[0]);

        $this->failDispatch = false;
        $this->assertSame(200, $this->receiver()->receive($body, $sig, $ts)[0]);
        $this->assertCount(1, $this->dispatched);
    }

    /** The service signs exactly this way (comms-service CommsSignature); a drift breaks every product. */
    public function test_signature_scheme_matches_the_service(): void
    {
        $secret = base64_encode('0123456789abcdef0123456789abcdef');
        $expected = base64_encode(hash_hmac('sha256', '1700000000.{"a":1}', '0123456789abcdef0123456789abcdef', true));

        $this->assertSame($expected, WebhookSignature::sign('{"a":1}', '1700000000', $secret));
    }
}
