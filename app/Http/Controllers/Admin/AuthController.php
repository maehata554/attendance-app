<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * 管理者ログイン画面を表示する。
     *
     * @return View 管理者ログイン画面のビュー
     */
    public function showLoginForm(): View
    {
        return view('admin.admin-login');
    }
    /**
     * 管理者をログインさせる。
     *
     * @param AdminLoginRequest $request 管理者ログインリクエスト
     * @return RedirectResponse リダイレクトレスポンス
     */
    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('admin')->attempt($credentials)) {
            return back()->withErrors([
                'email' => 'ログイン情報が登録されていません',
            ])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->route('admin.attendance-list');
    }

    /**
     * 管理者および一般ユーザーガードのログアウトとセッション再生成を行う。
     *
     * @return RedirectResponse 管理者ログイン画面へのリダイレクト
     */
    public function logout(): RedirectResponse
    {
        Auth::guard('admin')->logout();
        Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
