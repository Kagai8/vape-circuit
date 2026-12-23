<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class AfricaTalkingGateway
{
    /**
     * @param  array{username: string, api_key: string, base_url: string, sender_id: ?string, timeout: int, connect_timeout: int}  $config
     */
    public function send(string $to, string $message, array $config): SmsResult
    {
        $payload = [
            'username' => $config['username'],
            'to' => $to,
            'message' => $message,
        ];

        if (filled($config['sender_id'] ?? null)) {
            $payload['from'] = $config['sender_id'];
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withHeaders(['apiKey' => $config['api_key']])
                ->timeout(max(1, $config['timeout']))
                ->connectTimeout(max(1, $config['connect_timeout']))
                ->post(rtrim($config['base_url'], '/').'/messaging', $payload);
        } catch (ConnectionException $exception) {
            return SmsResult::failure("Could not reach Africa's Talking: ".Str::limit($exception->getMessage(), 220));
        } catch (Throwable $exception) {
            return SmsResult::failure("Africa's Talking request failed: ".Str::limit($exception->getMessage(), 220));
        }

        $json = $response->json();

        if (! $response->successful()) {
            $error = data_get($json, 'SMSMessageData.Message')
                ?? data_get($json, 'message')
                ?? data_get($json, 'error')
                ?? "Africa's Talking returned HTTP {$response->status()}.";

            return SmsResult::failure(Str::limit(is_string($error) ? $error : json_encode($error), 400));
        }

        $recipient = data_get($json, 'SMSMessageData.Recipients.0');

        if (is_array($recipient)) {
            $statusCode = (int) ($recipient['statusCode'] ?? 0);
            $status = (string) ($recipient['status'] ?? '');
            $messageId = isset($recipient['messageId']) ? (string) $recipient['messageId'] : null;

            if ($statusCode === 101 || strtolower($status) === 'success') {
                return SmsResult::success($messageId, $status !== '' ? $status : 'Success');
            }

            $error = $status !== '' ? $status : "Africa's Talking did not accept the message (code {$statusCode}).";

            return SmsResult::failure(Str::limit($error, 400), $messageId, $status !== '' ? $status : null);
        }

        $error = data_get($json, 'SMSMessageData.Message')
            ?? data_get($json, 'message')
            ?? "Africa's Talking returned an unexpected response.";

        return SmsResult::failure(Str::limit(is_string($error) ? $error : json_encode($error), 400));
    }
}
