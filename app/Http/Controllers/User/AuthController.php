<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLoginForm(): View
    {
        return view('user.user-login');
    }

    public function login(UserLoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('user')->attempt($credentials)) {
            return back()->withErrors([
                'email' => 'ログイン情報が登録されていません',
            ])->onlyInput('email');
        }
        $request->session()->regenerate();
        return redirect()->route('user.attendance');
    }
    public function logout(): RedirectResponse
    {
        Auth::guard('user')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
        return redirect()->route('user.login');
    }
}
