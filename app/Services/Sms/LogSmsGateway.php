<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LogSmsGateway
{
    public function send(string $to, string $message): SmsResult
    {
        $id = 'log-'.Str::lower(Str::random(10));

        Log::info('SMS captured by log provider', [
            'to' => $to,
            'message' => $message,
            'message_id' => $id,
        ]);

        return SmsResult::success($id, 'Captured');
    }
}
