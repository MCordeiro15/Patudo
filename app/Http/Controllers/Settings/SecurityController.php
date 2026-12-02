<?php

/**
 * Controlador web para definições de segurança. Permite alterar password, ativar/desativar 2FA e gerir passkeys.
 * Web controller for security settings. Allows changing password, enabling/disabling 2FA, and managing passkeys.
 */
namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SecurityController extends Controller
{
    /**
     * Redirect the legacy security settings URL to the unified settings page.
     */
    public function edit(): RedirectResponse
    {
        return to_route('profile.edit');
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
