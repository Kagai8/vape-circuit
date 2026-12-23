<?php

namespace App\Console\Commands;

use App\Mail\SmokeTestMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendTestMailCommand extends Command
{
    protected $signature = 'app:mail-test
                            {email : Recipient address for the test message}
                            {--sync : Send immediately instead of queueing}';

    protected $description = 'Send or queue a test email to verify mail configuration';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Provide a valid email address.');

            return self::FAILURE;
        }

        if ($this->option('sync')) {
            Mail::to($email)->sendNow(new SmokeTestMail);
            $this->info("Sent test email to {$email}.");

            return self::SUCCESS;
        }

        Mail::to($email)->queue(new SmokeTestMail);
        $this->info("Queued test email to {$email}.");

        return self::SUCCESS;
    }
}
