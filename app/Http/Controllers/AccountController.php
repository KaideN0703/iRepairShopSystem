<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * The signed-in staff member's own account. Name, email and role stay managed under Users and roles.
 */
class AccountController extends Controller
{
    public function __construct(private AuditService $auditService) {}

    public function show(Request $request): View
    {
        return view('staff.account', ['account' => $request->user()]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'Choose a new password that is different from your current one.',
        ]);

        $user = $request->user();
        $user->password = Hash::make($validated['password']);
        $user->save();

        $this->auditService->log('user', "{$user->name} changed their own password.", user: $user);

        return redirect()
            ->route('account.show')
            ->with('status_message', 'Your password was updated.');
    }
}
