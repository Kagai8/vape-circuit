<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

class AccountController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('account/index', [
            'justVerified' => $request->boolean('verified'),
            'passkeys' => fn () => $user->passkeys()
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Passkey $passkey) => [
                    'id' => (string) $passkey->id,
                    'name' => $passkey->name,
                    'created_at' => $passkey->created_at?->toIso8601String(),
                    'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ]);
    }
}
