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

class TemplateClientTest extends TestCase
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

    public function test_submit_posts_the_template_and_returns_the_record(): void
    {
        $template = ['name' => 'new_message', 'category' => 'utility', 'language' => 'en', 'body' => 'Hi {{1}}', 'examples' => ['Maria']];

        $result = $this->client($this->json(201, ['template' => ['id' => '7', 'name' => 'portify_new_message', 'language' => 'en', 'category' => 'utility', 'status' => 'pending']]))
            ->submitTemplate($template);

        $this->assertSame('portify_new_message', $result['name']);
        $this->assertSame('POST', $this->history[0]['request']->getMethod());
        $this->assertSame('/api/v1/whatsapp/templates', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame($template, json_decode((string) $this->history[0]['request']->getBody(), true));
    }

    public function test_what_to_fix_comes_back_as_a_rejection(): void
    {
        try {
            $this->client($this->json(422, ['error' => 'invalid', 'detail' => 'Placeholders must run {{1}}, {{2}}, ... without gaps.']))
                ->submitTemplate(['name' => 'x', 'category' => 'utility', 'language' => 'en', 'body' => 'Hi {{2}}']);
            $this->fail('expected a rejection');
        } catch (CommsRequestRejected $e) {
            $this->assertSame('invalid', $e->errorCode);
            $this->assertStringContainsString('without gaps', $e->getMessage());
        }
    }

    public function test_list_returns_the_products_templates(): void
    {
        $rows = $this->client($this->json(200, ['templates' => [['id' => '1', 'name' => 'portify_a', 'language' => 'en', 'category' => 'utility', 'status' => 'approved', 'rejected_reason' => null]]]))
            ->templates();

        $this->assertSame(['portify_a'], array_column($rows, 'name'));
        $this->assertSame('GET', $this->history[0]['request']->getMethod());
    }

    public function test_the_fake_prefixes_names_and_lists_newest_first(): void
    {
        $fake = new FakeCommsClient;
        $fake->submitTemplate(['name' => 'a', 'category' => 'utility', 'language' => 'en']);
        $fake->submitTemplate(['name' => 'portify_b', 'category' => 'utility', 'language' => 'fr']);

        $this->assertSame(['portify_b', 'portify_a'], array_column($fake->templates(), 'name'));
        $this->assertSame('pending', $fake->templates()[0]['status']);

        $fake->rejectNext('invalid');
        $this->expectException(CommsRequestRejected::class);
        $fake->submitTemplate(['name' => 'c', 'category' => 'utility', 'language' => 'en']);
    }
}
