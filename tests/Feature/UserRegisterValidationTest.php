<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRegisterValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    private function test_名前以外のユーザー情報(array $overrides = []): array
    {
        return array_merge([
            'name' => '',
            'email' => 'taro@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    public function test_名前が未入力の場合、バリデーションメッセージが表示される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', $this->test_名前以外のユーザー情報());

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'name' => 'お名前を入力してください',
        ]);
        $this->assertDatabaseMissing('users', [
            'email' => 'taro@example.com',
        ]);
    }

    public function test_メールアドレスが未入力の場合、バリデーションメッセージが表示される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', $this->test_名前以外のユーザー情報([
            'name' => '山田 太郎',
            'email' => '',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
    }

    public function test_パスワードを8文字未満の場合、バリデーションメッセージが表示される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', $this->test_名前以外のユーザー情報([
            'name' => '山田 太郎',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'password' => 'パスワードは8文字以上で入力してください',
        ]);
    }

    public function test_確認用パスワードと一致しない場合、バリデーションメッセージが表示される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', $this->test_名前以外のユーザー情報([
            'name' => '山田 太郎',
            'password' => 'password123',
            'password_confirmation' => 'password456',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'password' => 'パスワードと一致しません',
        ]);
    }

    public function test_パスワードが未入力の場合、バリデーションメッセージが表示される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', $this->test_名前以外のユーザー情報([
            'name' => '山田 太郎',
            'password' => '',
            'password_confirmation' => '',
        ]));

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
    }

    public function test_ユーザー情報を入力するとデータベースに保存される(): void
    {
        $this->get('/register')->assertStatus(200);

        $response = $this->post('/register', [
            'name' => '佐藤 花子',
            'email' => 'hanako@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertDatabaseHas('users', [
            'name' => '佐藤 花子',
            'email' => 'hanako@example.com',
        ]);

        $registeredUser = User::where('email', 'hanako@example.com')->first();
        $this->assertNotNull($registeredUser);
        $this->assertAuthenticatedAs($registeredUser, 'user');
    }
}
