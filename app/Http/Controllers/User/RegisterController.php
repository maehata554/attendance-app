<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /**
     * 一般ユーザー会員登録画面を表示する。
     *
     * @return View 会員登録画面のビュー
     */
    public function showRegisterForm(): View
    {
        return view('user.register');
    }

    /**
     * 一般ユーザーの会員登録処理を行う。
     *
     * @param  UserRegisterRequest  $request  バリデーション済みの登録リクエスト
     * @return RedirectResponse 登録後のリダイレクトレスポンス
     */
    public function register(UserRegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        // 登録後に一般ユーザーとしてログインさせる
        Auth::guard('user')->login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()->route('verification.notice');
    }
}
