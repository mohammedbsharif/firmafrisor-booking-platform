<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Show the login form
     */
    public function showLogin()
    {
        return view('central.auth.login');
    }

    /**
     * Handle login attempt
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $credentials = $request->only('email', 'password');

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            // Redirect to tenant dashboard or admin area
            return redirect()->intended('/admin');
        }

        throw ValidationException::withMessages([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    /**
     * Handle logout
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /**
     * Show registration form (currently unused - users register via tenant creation)
     */
    public function showRegister()
    {
        return redirect()->route('tenant.create');
    }

    /**
     * Show forgot password form
     */
    public function showForgotPassword()
    {
        return view('central.auth.forgot-password');
    }

    /**
     * Send password reset link
     */
    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        // TODO: Implement password reset functionality
        return back()->with('status', 'Password reset link sent! (Feature coming soon)');
    }

    /**
     * Show reset password form
     */
    public function showResetPassword($token)
    {
        return view('central.auth.reset-password', ['token' => $token]);
    }

    /**
     * Reset password
     */
    public function resetPassword(Request $request)
    {
        // TODO: Implement password reset functionality
        return redirect()->route('login')->with('status', 'Password reset! (Feature coming soon)');
    }
}