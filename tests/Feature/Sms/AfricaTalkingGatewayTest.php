<?php

namespace Tests\Feature\Sms;

use App\Services\Sms\AfricaTalkingGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AfricaTalkingGatewayTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return array_merge([
            'username' => 'sandbox',
            'api_key' => 'atsk_sandbox_key',
            'base_url' => 'https://api.sandbox.africastalking.com/version1',
            'sender_id' => 'VapeTest',
            'timeout' => 5,
            'connect_timeout' => 3,
        ], $overrides);
    }

    public function test_it_posts_the_expected_form_payload_and_parses_a_successful_recipient(): void
    {
        Http::fake([
            'https://api.sandbox.africastalking.com/version1/messaging' => Http::response([
                'SMSMessageData' => [
                    'Message' => 'Sent to 1/1 Total Cost: KES 0.8000',
                    'Recipients' => [
                        [
                            'number' => '+254712345678',
                            'cost' => 'KES 0.8000',
                            'status' => 'Success',
                            'statusCode' => 101,
                            'messageId' => 'ATXid_abc123',
                        ],
                    ],
                ],
            ]),
        ]);

        $result = app(AfricaTalkingGateway::class)->send(
            '+254712345678',
            'Vape Circuit test message',
            $this->config(),
        );

        $this->assertTrue($result->success);
        $this->assertSame('ATXid_abc123', $result->messageId);
        $this->assertSame('Success', $result->providerStatus);
        $this->assertNull($result->error);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.sandbox.africastalking.com/version1/messaging'
                && $request->method() === 'POST'
                && $request->hasHeader('apiKey', 'atsk_sandbox_key')
                && $request->hasHeader('Accept', 'application/json')
                && $request['username'] === 'sandbox'
                && $request['to'] === '+254712345678'
                && $request['message'] === 'Vape Circuit test message'
                && $request['from'] === 'VapeTest';
        });
    }

    public function test_omits_from_when_no_sender_id_is_configured(): void
    {
        Http::fake([
            '*' => Http::response([
                'SMSMessageData' => [
                    'Recipients' => [[
                        'number' => '+254712345678',
                        'status' => 'Success',
                        'statusCode' => 101,
                        'messageId' => 'ATXid_no_sender',
                    ]],
                ],
            ]),
        ]);

        $result = app(AfricaTalkingGateway::class)->send(
            '+254712345678',
            'Hello',
            $this->config(['sender_id' => null]),
        );

        $this->assertTrue($result->success);

        Http::assertSent(fn (Request $request): bool => ! isset($request['from']));
    }

    public function test_it_returns_a_failure_when_the_recipient_is_rejected(): void
    {
        Http::fake([
            '*' => Http::response([
                'SMSMessageData' => [
                    'Message' => 'Sent to 0/1',
                    'Recipients' => [[
                        'number' => '+254712345678',
                        'status' => 'InvalidSenderId',
                        'statusCode' => 403,
                        'messageId' => 'ATXid_rejected',
                    ]],
                ],
            ]),
        ]);

        $result = app(AfricaTalkingGateway::class)->send(
            '+254712345678',
            'Hello',
            $this->config(),
        );

        $this->assertFalse($result->success);
        $this->assertSame('InvalidSenderId', $result->error);
        $this->assertSame('InvalidSenderId', $result->providerStatus);
        $this->assertSame('ATXid_rejected', $result->messageId);
    }

    public function test_it_surfaces_http_errors_without_exposing_the_api_key(): void
    {
        Http::fake([
            '*' => Http::response([
                'SMSMessageData' => [
                    'Message' => 'Invalid API key',
                ],
            ], 401),
        ]);

        $result = app(AfricaTalkingGateway::class)->send(
            '+254712345678',
            'Hello',
            $this->config(),
        );

        $this->assertFalse($result->success);
        $this->assertSame('Invalid API key', $result->error);
        $this->assertStringNotContainsString('atsk_sandbox_key', (string) $result->error);
    }

    public function test_it_catches_connection_failures(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection timed out');
        });

        $result = app(AfricaTalkingGateway::class)->send(
            '+254712345678',
            'Hello',
            $this->config(),
        );

        $this->assertFalse($result->success);
        $this->assertStringContainsString("Could not reach Africa's Talking", (string) $result->error);
    }
}
