<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Every registration waits without a role until an Admin chooses one; nothing about
     * the role or status is ever read from the request.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = new User([
            // Only these fields come from the form.
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
            'status' => User::STATUS_PENDING,
            'is_active' => false,
        ]);

        $user->role = User::ROLE_PENDING;
        $user->save();

        event(new Registered($user));

        app(AuditLogger::class)->log('user.registered', $user, new: [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ]);

        return redirect()->route('login')->with(
            'status',
            'Registration submitted successfully. An administrator will review your account before you can sign in.'
        );
    }
}
