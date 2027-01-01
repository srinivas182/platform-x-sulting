<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

/** Setting up two-step sign-in. Staff cannot open HQ until this is done. */
class TwoStepController
{
    public function show(Request $request, EnableTwoFactorAuthentication $enable): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->two_factor_confirmed_at !== null) {
            return $request->session()->has('codes')
                ? Inertia::render('auth/two-step-setup', ['codes' => $request->session()->get('codes')])
                : redirect($user->home());
        }
        if ($user->two_factor_secret === null) {
            $enable($user);
            $user->refresh();
        }

        return Inertia::render('auth/two-step-setup', [
            'qr' => $user->twoFactorQrCodeSvg(),
            'secret' => Fortify::currentEncrypter()->decrypt((string) $user->getAttribute('two_factor_secret')),
        ]);
    }

    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 409);
        try {
            $confirm($user, $request->string('code')->value());
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => 'That code did not match. Wait for the next one in your app, then type it.']);
        }

        return to_route('two-step.setup')->with('codes', $user->recoveryCodes());
    }

    public function newCodes(Request $request, GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at === null, 409);
        $generate($user);

        return to_route('two-step.setup')->with('codes', $user->refresh()->recoveryCodes());
    }
}
