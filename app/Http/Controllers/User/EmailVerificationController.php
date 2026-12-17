<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    /**
     * メール認証誘導画面を表示する。
     */
    public function notice(): View|RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard('user')->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('user.attendance');
        }

        // 提示されたメール認証Bladeのファイル名に合わせて調整してください
        return view('auth.verify-email');
    }

    /**
     * メール内の認証リンクをクリックした際の認証処理。
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard('user')->user();

        if ((int) $user->getKey() !== $id) {
            abort(403);
        }

        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return redirect()->route('user.attendance')->with('message', 'メール認証が完了しました。');
    }

    /**
     * 認証メールを再送する
     */
    public function resend(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::guard('user')->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('user.attendance');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('message', '認証メールを再送しました。');
    }
}
