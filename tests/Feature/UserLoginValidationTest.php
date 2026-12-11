<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserLoginValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    private function test_user_register(): User
    {
        return User::factory()->create([
            'name' => '一般 ユーザー',
            'email' => 'user@example.com',
            'password' => Hash::make('password123'),
        ]);
    }

    // 一般ユーザーのログインテスト
    private function test_admin_register(): Admin
    {
        return Admin::create([
            'name' => '管理 ユーザー',
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
        ]);
    }

    public function test_メールアドレスが未入力の場合、エラーメッセージが表示される(): void
    {
        $this->test_user_register();
        $this->get('/login')->assertStatus(200);

        $response = $this->post('/login', [
            'email' => '',
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
    }

    public function test_パスワードが未入力の場合、エラーメッセージが表示される(): void
    {
        $this->test_user_register();
        $this->get('/login')->assertStatus(200);

        $response = $this->post('/login', [
            'email' => 'user@example.com',
            'password' => '',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
    }

    public function test_登録内容が一致しない場合、エラーメッセージが表示される(): void
    {
        $this->test_user_register();
        $this->get('/login')->assertStatus(200);

        $response = $this->post('/login', [
            'email' => 'wrong-user@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);
    }

    // 管理者のログインテスト
    public function test_管理者のメールアドレスが未入力の場合、エラーメッセージが表示される(): void
    {
        $this->test_admin_register();
        $this->get('/admin/login')->assertStatus(200);

        $response = $this->post('/admin/login', [
            'email' => '',
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
    }

    public function test_管理者のパスワードが未入力の場合、エラーメッセージが表示される(): void
    {
        $this->test_admin_register();
        $this->get('/admin/login')->assertStatus(200);

        $response = $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => '',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
    }

    public function test_管理者の登録内容が一致しない場合、エラーメッセージが表示される(): void
    {
        $this->test_admin_register();
        $this->get('/admin/login')->assertStatus(200);

        $response = $this->post('/admin/login', [
            'email' => 'wrong-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);
    }
}
