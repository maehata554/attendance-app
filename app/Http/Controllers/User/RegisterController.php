<?php

namespace App\Http\Controllers\User;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\UserRegisterRequest;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    public function showRegisterForm(): View
    {
        return view('user.register');
    }
    public function register(UserRegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password'])
        ]);
        //登録後に一般ユーザーとしてログインさせる
        Auth::guard('user')->login($user);
        $request->session()->regenerate();
        return redirect()->route('user.attendance');
    }
}
