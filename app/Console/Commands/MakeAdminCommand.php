<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MakeAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:make-admin
                            {email : Email address of the administrator}
                            {--name= : Display name used when creating a new account}
                            {--password= : Password used when creating a new account}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an administrator account or promote an existing user';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Provide a valid email address.');

            return self::FAILURE;
        }

        $this->callSilently('db:seed', [
            '--class' => RolesAndPermissionsSeeder::class,
            '--force' => true,
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();
        $generatedPassword = null;

        if ($user === null) {
            $password = $this->option('password');

            if (is_string($password) && $password !== '' && strlen($password) < 8) {
                $this->error('The password must be at least 8 characters long.');

                return self::FAILURE;
            }

            if (! is_string($password) || $password === '') {
                $password = Str::password(20);
                $generatedPassword = $password;
            }

            $user = User::create([
                'name' => $this->option('name') ?: Str::headline(Str::before($email, '@')),
                'email' => $email,
                'password' => Hash::make($password),
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            $this->info("Created administrator account for {$email}.");
        } else {
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            $this->info("Promoted existing account {$email} to administrator.");
        }

        $user->syncRoles(['admin']);

        if ($generatedPassword !== null) {
            $this->newLine();
            $this->warn('Generated password (shown once): '.$generatedPassword);
        }

        return self::SUCCESS;
    }
}
