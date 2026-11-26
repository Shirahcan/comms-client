<?php

namespace Shirahcan\CommsClient\Tests;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Shirahcan\CommsClient\CommsServiceClient;
use Shirahcan\CommsClient\Exceptions\CommsRequestRejected;
use Shirahcan\CommsClient\FakeCommsClient;

class EnrolmentClientTest extends TestCase
{
    /** @var array<int, array> */
    private array $history = [];

    private function client(Response ...$responses): CommsServiceClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new CommsServiceClient('http://127.0.0.1:8012', 'k', 15, new Guzzle(['handler' => $stack, 'base_uri' => 'http://127.0.0.1:8012/']));
    }

    private function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    public function test_start_sends_the_template_and_returns_the_outcome(): void
    {
        $result = $this->client($this->json(200, ['outcome' => 'started', 'enrolment' => ['person_ref' => 'u1', 'state' => 'code_sent', 'pending_phone' => '15551234567']]))
            ->startEnrolment('u1', '15551234567', 'portify_verify_code', 'en');

        $this->assertTrue($result->ok());
        $this->assertSame('code_sent', $result->enrolment->state);
        $this->assertSame(
            ['person_ref' => 'u1', 'phone' => '15551234567', 'template' => ['name' => 'portify_verify_code', 'language' => 'en']],
            json_decode((string) $this->history[0]['request']->getBody(), true),
        );
    }

    public function test_refusals_the_person_can_act_on_are_results_not_exceptions(): void
    {
        $client = $this->client(
            $this->json(422, ['outcome' => 'wrong_code', 'enrolment' => ['person_ref' => 'u1', 'state' => 'code_sent']]),
            $this->json(429, ['outcome' => 'throttled', 'enrolment' => null]),
            $this->json(422, ['outcome' => 'send_failed', 'error' => 'undeliverable', 'enrolment' => null]),
        );

        $this->assertSame('wrong_code', $client->verifyEnrolment('u1', '000000', 'ok')->outcome);
        $this->assertSame('throttled', $client->startEnrolment('u1', '15551234567', 't', 'en')->outcome);
        $failed = $client->startEnrolment('u1', '15551234567', 't', 'en');
        $this->assertSame(['send_failed', 'undeliverable'], [$failed->outcome, $failed->error]);
    }

    public function test_a_validation_error_still_throws(): void
    {
        $this->expectException(CommsRequestRejected::class);
        $this->client($this->json(422, ['message' => 'The phone field format is invalid.', 'errors' => ['phone' => ['x']]]))
            ->startEnrolment('u1', 'abc', 't', 'en');
    }

    public function test_status_and_stop(): void
    {
        $client = $this->client(
            $this->json(200, ['enrolment' => null]),
            $this->json(200, ['enrolment' => ['person_ref' => 'u1', 'state' => 'stopped', 'stopped_via' => 'product']]),
        );

        $this->assertNull($client->enrolment('u1'));
        $this->assertSame('stopped', $client->stopEnrolment('u1')->state);
    }

    public function test_the_fake_walks_the_whole_sign_up(): void
    {
        $fake = new FakeCommsClient;

        $this->assertSame('started', $fake->startEnrolment('u1', '15551234567', 't', 'en')->outcome);
        $this->assertSame('wrong_code', $fake->verifyEnrolment('u1', '000000', 'ok')->outcome);
        $verified = $fake->verifyEnrolment('u1', '123456', 'I agree');
        $this->assertSame(['verified', '15551234567'], [$verified->outcome, $verified->enrolment->phone]);
        $this->assertSame('stopped', $fake->stopEnrolment('u1')->state);

        $fake->rejectNext('undeliverable');
        $this->assertSame('undeliverable', $fake->startEnrolment('u2', '15550000000', 't', 'en')->error);
    }
}
