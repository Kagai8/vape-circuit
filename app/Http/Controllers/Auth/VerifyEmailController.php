<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;

class VerifyEmailController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|JsonResponse
    {
        $id = $request->route('id');
        $user = is_numeric($id) ? User::query()->find((int) $id) : null;
        $hash = (string) $request->route('hash');

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'This verification link is no longer valid.');
        }

        $newlyVerified = false;

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
            $newlyVerified = true;
        }

        $guard = Auth::guard('web');

        if ($guard->guest()) {
            $guard->login($user);
            $request->session()->regenerate();
        }

        $target = rtrim((string) Fortify::redirects('email-verification', '/account'), '/').'?verified=1';
        $message = $newlyVerified
            ? 'Email verified — welcome to Vape Circuit.'
            : 'Your email is already verified.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'redirect' => $target,
            ]);
        }

        return redirect()->intended($target)->with('success', $message);
    }
}
