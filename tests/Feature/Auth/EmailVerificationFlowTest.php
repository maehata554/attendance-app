<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationFlowTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic feature test example.
     */
    public function test_example(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
    public function test_会員登録後_認証メールが送信される(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $user = User::where('email', 'test@example.com')->first();
        $this->assertNotNull($user);

        Notification::assertSentTo($user, VerifyEmail::class);

        $response->assertRedirect(route('verification.notice'));
    }
    public function test_メール認証誘導画面で認証はこちらからボタンを押下するとメール認証サイトに遷移する(): void
    {
        $user = User::factory()->unverified()->create();

        // 誘導画面の表示と「認証はこちらから」リンクを確認
        $noticeResponse = $this->actingAs($user, 'user')->get(route('verification.notice'));
        $noticeResponse->assertStatus(200);
        $noticeResponse->assertViewIs('auth.verify-email');
        $noticeResponse->assertSee('認証はこちらから');
        $noticeResponse->assertSee('http://localhost:8025', false);

        // 署名付きURLを生成してアクセス（メール認証完了相当）
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $response = $this->actingAs($user, 'user')->get($verificationUrl);
        $response->assertRedirect(route('user.attendance'));
    }
    public function test_メール認証サイトのメール認証を完了すると_勤怠登録画面に遷移する(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $response = $this->actingAs($user, 'user')->get($verificationUrl);

        $this->assertNotNull($user->fresh()->email_verified_at);
        $response->assertRedirect(route('user.attendance'));

        $followResponse = $this->actingAs($user->fresh(), 'user')->get(route('user.attendance'));
        $followResponse->assertStatus(200);
        $followResponse->assertViewIs('user.attendance-register');
    }
}