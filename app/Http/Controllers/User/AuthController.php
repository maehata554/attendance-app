<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * 一般ユーザーログイン画面を表示する。
     *
     * @return View 一般ユーザーログイン画面のビュー
     */
    public function showLoginForm(): View
    {
        return view('user.user-login');
    }
    /**
     * 一般ユーザーのログイン処理を行う。
     *
     * @param  UserLoginRequest  $request  バリデーション済みのログインリクエスト
     * @return RedirectResponse 認証成功時は打刻画面、失敗時はログイン画面へのリダイレクトレスポンス
     */
    public function login(UserLoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('user')->attempt($credentials)) {
            return back()->withErrors([
                'email' => 'ログイン情報が登録されていません',
            ])->onlyInput('email');
        }
        $request->session()->regenerate();
        
        /** @var \App\Models\User $user */
        $user = Auth::guard('user')->user();

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return redirect()->route('user.attendance');
    }

    /**
     * 一般ユーザーガードのログアウトとセッション再生成を行う。
     *
     * @return RedirectResponse 一般ユーザーログイン画面へのリダイレクト
     */
    public function logout(): RedirectResponse
    {
        Auth::guard('user')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('user.login');
    }
}
