<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakRecord;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DetailShow extends TestCase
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

    private function loginUser(User $user, string $password = 'password123'): void
    {
        $this->get('/login')->assertStatus(200);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertRedirect(route('user.attendance'));
        $this->assertAuthenticatedAs($user, 'user');
    }

    private function detailShow(User $user, Attendance $attendance)
    {
        $this->loginUser($user);

        return $this->get('/attendance/detail/' . $attendance->id);
    }

    public function test_勤怠詳細画面の名前がログインユーザーの氏名になっている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '山田 太郎',
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠詳細ページを開く
        $response = $this->detailShow($user, $attendance);

        // 3. 名前欄を確認する
        $response->assertStatus(200);
        $response->assertSee('value="山田 太郎"', false);
    }

    public function test_勤怠詳細画面の日付が選択した日付になっている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠詳細ページを開く
        $response = $this->detailShow($user, $attendance);

        // 3. 日付欄を確認する
        $response->assertStatus(200);
        $response->assertSee('value="2026"', false);
        $response->assertSee('value="12/07"', false);
    }

    public function test_出勤退勤にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 15, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 30, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠詳細ページを開く
        $response = $this->detailShow($user, $attendance);

        // 3. 出勤・退勤欄を確認する
        $response->assertStatus(200);
        $response->assertSee('name="new_clock_in"', false);
        $response->assertSee('value="09:15"', false);
        $response->assertSee('name="new_clock_out"', false);
        $response->assertSee('value="18:30"', false);
    }

    public function test_休憩にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);
        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 12, 45, 0),
        ]);

        // 2. 勤怠詳細ページを開く
        $response = $this->detailShow($user, $attendance);

        // 3. 休憩欄を確認する
        $response->assertStatus(200);
        $response->assertSee('name="new_break_in[0]"', false);
        $response->assertSee('value="12:00"', false);
        $response->assertSee('name="new_break_out[0]"', false);
        $response->assertSee('value="12:45"', false);
    }
}
