<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse|JsonResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Silakan autentikasi terlebih dahulu untuk mengakses Sistem e-SPL.',
            ], 401);
        }

        $demoUsers = app()->environment('local', 'testing')
            ? User::query()
                ->with('department')
                ->where('is_active', true)
                ->orderBy('role')
                ->orderBy('id')
                ->get()
            : collect();

        return view('auth.login', [
            'demoUsers' => $demoUsers,
            'brandConfig' => AppSetting::printConfig(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->is_active) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Akun tidak ditemukan atau dalam status nonaktif.']);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah keluar dari sistem e-SPL.');
    }
}
