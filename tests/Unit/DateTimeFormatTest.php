<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;
use Carbon\Carbon;

class DateTimeFormatTest extends TestCase
{
    /**
     * A basic unit test example.
     */
    public function test_example(): void
    {
        $this->assertTrue(true);
    }

    public function test_現在日時が打刻画面と同じ日付と時刻の形式に整形される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 21, 58, 0));

        $user = User::factory()->create();

        // 1. 勤怠打刻画面を開く
        $response = $this->actingAs($user, 'user')->get('/attendance');

        // 2. 画面に表示されている日時情報を確認する
        $response->assertStatus(200);
        $response->assertSee('2026-12-06(日)');
        $response->assertSee('21:58');
    }
}
