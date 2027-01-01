<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        // Registration is only open when the owner has set an invite code.
        abort_unless((bool) config('negahban.invite_code'), 404);

        return view('auth.register');
    }

    public function register(Request $request)
    {
        abort_unless((bool) config('negahban.invite_code'), 404);

        $data = $request->validate([
            'name'        => ['required', 'string', 'max:120'],
            'email'       => ['required', 'email', 'max:190', 'unique:users,email'],
            'password'    => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'invite_code' => ['required', 'string'],
        ]);

        // Invite code keeps registration to people the owner actually invited,
        // not the whole internet. Compared in constant time.
        if (! hash_equals((string) config('negahban.invite_code'), (string) $data['invite_code'])) {
            throw ValidationException::withMessages([
                'invite_code' => 'That invite code is not valid.',
            ]);
        }

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => $data['password'], // hashed by the model cast
            'role'     => 'operator',        // friends never get admin / intrusive scans
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Throttling is applied at the route level (rule 5).
        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Those credentials do not match our records.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
