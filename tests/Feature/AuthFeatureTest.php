<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AuthFeatureTest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic feature test example.
     */

    //認証機能(一般ユーザー）
    public function test_名前が未入力の場合バリデーションメッセージが表示される(): void
    {
        $this->get('/register');
        $response = $this->post('/register', [
            'name' => '',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);



        $response->assertSessionHasErrors('name');

        $follow = $this->followRedirects($response);
        $follow->assertSee('お名前を入力してください');
    }

}
