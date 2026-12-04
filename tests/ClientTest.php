<?php

namespace Shirahcan\CommsClient\Tests;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Shirahcan\CommsClient\CommsServiceClient;
use Shirahcan\CommsClient\Exceptions\CommsRequestRejected;
use Shirahcan\CommsClient\Exceptions\CommsServiceUnavailable;
use Shirahcan\CommsClient\Exceptions\CommsUnauthorized;
use Shirahcan\CommsClient\FakeCommsClient;

class ClientTest extends TestCase
{
    /** @var array<int, array> */
    private array $history = [];

    private function client(Response|\Throwable ...$responses): CommsServiceClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new CommsServiceClient('http://127.0.0.1:8012', 'test-key', 15,
            new Guzzle(['handler' => $stack, 'base_uri' => 'http://127.0.0.1:8012/']));
    }

    private function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    private function sentBody(int $i = 0): array
    {
        return json_decode((string) $this->history[$i]['request']->getBody(), true) ?? [];
    }

    public function test_whoami_sends_the_key_as_a_bearer_header_only(): void
    {
        $this->assertSame('portify', $this->client($this->json(200, ['product' => 'portify']))->whoami());

        $request = $this->history[0]['request'];
        $this->assertSame('Bearer test-key', $request->getHeaderLine('Authorization'));
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('/api/v1/whoami', $request->getUri()->getPath());
    }

    public function test_send_template_shape_and_record(): void
    {
        $client = $this->client($this->json(201, ['message' => [
            'id' => 'u1', 'wa_message_id' => 'wamid.1', 'direction' => 'out', 'kind' => 'template',
            'counterpart' => ['number' => '15551234567'], 'status' => 'accepted', 'product_ref' => 'n:9',
        ]]));

        $m = $client->sendTemplate('15551234567', 'portify_new_message', 'en', ['Study Permit'], 'l/x', 'n:9');

        $this->assertSame(['u1', 'wamid.1', 'accepted', 'n:9', '15551234567'], [$m->id, $m->waMessageId, $m->status, $m->productRef, $m->counterpartNumber]);
        $this->assertSame([
            'to' => '15551234567', 'kind' => 'template',
            'template' => ['name' => 'portify_new_message', 'language' => 'en', 'params' => ['Study Permit'], 'button_url_suffix' => 'l/x'],
            'product_ref' => 'n:9', 'number_role' => 'primary',
        ], $this->sentBody());
    }

    public function test_send_template_asks_for_quiet_hours_and_a_bundle(): void
    {
        $this->client($this->json(202, ['message' => ['id' => 'u3', 'status' => 'scheduled']]))
            ->sendTemplate('15551234567', 't', 'en', [], null, null, 'primary', ['quiet' => true, 'timezone' => 'America/Toronto', 'bundle_key' => 'conversation:c1']);

        $body = $this->sentBody();
        $this->assertSame([true, 'America/Toronto', 'conversation:c1'], [$body['quiet'], $body['timezone'], $body['bundle_key']]);
    }

    public function test_send_text_omits_absent_fields(): void
    {
        $this->client($this->json(201, ['message' => ['id' => 'u2', 'status' => 'accepted']]))->sendText('15551234567', 'Hi');

        $this->assertSame(['to' => '15551234567', 'kind' => 'text', 'body' => 'Hi', 'number_role' => 'primary'], $this->sentBody());
    }

    public function test_a_window_refusal_is_rejected_and_carries_the_record(): void
    {
        $client = $this->client($this->json(422, [
            'error' => 'window_closed', 'detail' => 'More than 24 hours',
            'message' => ['id' => 'u3', 'status' => 'failed', 'error' => ['code' => 'window_closed']],
        ]));

        try {
            $client->sendText('15551234567', 'Hi');
            $this->fail('expected a refusal');
        } catch (CommsRequestRejected $e) {
            $this->assertSame('window_closed', $e->errorCode);
            $this->assertSame('More than 24 hours', $e->getMessage());
            $this->assertSame('u3', $e->record?->id);
            $this->assertTrue($e->record->failed());
        }
    }

    public function test_rate_limits_and_outages_are_unavailable(): void
    {
        $client = $this->client(
            $this->json(503, ['error' => 'rate_limited', 'detail' => 'slow down']),
            new ConnectException('refused', new Request('GET', 'x')),
        );

        foreach (['rate_limited', 'unreachable'] as $expected) {
            try {
                $client->whoami();
                $this->fail('expected unavailable');
            } catch (CommsServiceUnavailable $e) {
                $this->assertSame($expected, $e->errorCode);
            }
        }
    }

    public function test_a_bad_key_is_unauthorized(): void
    {
        $this->expectException(CommsUnauthorized::class);
        $this->client($this->json(401, ['error' => 'unauthorized']))->whoami();
    }

    public function test_the_fake_records_sends_and_refuses_on_request(): void
    {
        $fake = new FakeCommsClient;
        $fake->sendTemplate('15551234567', 't', 'en', ['a']);
        $this->assertCount(1, $fake->sentOf('template'));

        $fake->rejectNext('window_closed');
        $this->expectException(CommsRequestRejected::class);
        $fake->sendText('15551234567', 'x');
    }
}
