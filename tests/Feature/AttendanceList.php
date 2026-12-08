<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakRecord;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceList extends TestCase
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

    public function test_自分が行った勤怠情報が全て表示されている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $otherUser = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);

        $attendance1 = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-02',
            'clock_in' => Carbon::create(2026, 12, 2, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 2, 18, 0, 0),
            'status' => '退勤済',
        ]);
        BreakRecord::create([
            'attendance_id' => $attendance1->id,
            'break_in' => Carbon::create(2026, 12, 2, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 2, 13, 0, 0),
        ]);

        $attendance2 = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-05',
            'clock_in' => Carbon::create(2026, 12, 5, 10, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 5, 17, 0, 0),
            'status' => '退勤済',
        ]);
        BreakRecord::create([
            'attendance_id' => $attendance2->id,
            'break_in' => Carbon::create(2026, 12, 5, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 5, 12, 30, 0),
        ]);

        // 他人の勤怠データは表示されないことを確認するためのデータ
        Attendance::create([
            'user_id' => $otherUser->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 7, 11, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 21, 22, 0),
            'status' => '退勤済',
        ]);

        $this->loginUser($user);

        // 2. 勤怠一覧ページを開く
        $response = $this->get('/attendance/list');

        // 3. 自分の勤怠情報がすべて表示されていることを確認する
        $response->assertStatus(200);
        $response->assertSee('12/02(水)');
        $response->assertSee('09:00');
        $response->assertSee('18:00');
        $response->assertSee('1:00');
        $response->assertSee('8:00');

        $response->assertSee('12/05(土)');
        $response->assertSee('10:00');
        $response->assertSee('17:00');
        $response->assertSee('0:30');
        $response->assertSee('6:30');

        $response->assertDontSee('07:11');
        $response->assertDontSee('21:22');
    }

    public function test_勤怠一覧画面に遷移した際に現在の月が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. ユーザーにログインをする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $this->loginUser($user);

        // 2. 勤怠一覧ページを開く
        $response = $this->get('/attendance/list');

        // 現在の月が表示されていることを確認する
        $response->assertStatus(200);
        $response->assertSee('2026/12');
    }

    public function test_前月を押下した時に表示月の前月の情報が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-11-15',
            'clock_in' => Carbon::create(2026, 11, 15, 9, 15, 0),
            'clock_out' => Carbon::create(2026, 11, 15, 18, 15, 0),
            'status' => '退勤済',
        ]);
        $this->loginUser($user);

        // 2. 勤怠一覧ページを開く
        $currentMonthResponse = $this->get('/attendance/list');
        $currentMonthResponse->assertStatus(200);
        $currentMonthResponse->assertSee('2026/12');
        $currentMonthResponse->assertSee('href="?date=2026-11"', false);

        // 3. 「前月」ボタンを押す（前月URLへアクセスする）
        $previousMonthResponse = $this->get('/attendance/list?date=2026-11');
        $previousMonthResponse->assertStatus(200);
        $previousMonthResponse->assertSee('2026/11');
        $previousMonthResponse->assertSee('11/15(日)');
        $previousMonthResponse->assertSee('09:15');
        $previousMonthResponse->assertSee('18:15');
    }

    public function test_翌月を押下した時に表示月の翌月の情報が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2027-01-20',
            'clock_in' => Carbon::create(2027, 1, 20, 8, 45, 0),
            'clock_out' => Carbon::create(2027, 1, 20, 17, 45, 0),
            'status' => '退勤済',
        ]);
        $this->loginUser($user);

        // 2. 勤怠一覧ページを開く
        $currentMonthResponse = $this->get('/attendance/list');
        $currentMonthResponse->assertStatus(200);
        $currentMonthResponse->assertSee('2026/12');
        $currentMonthResponse->assertSee('href="?date=2027-01"', false);

        // 3. 「翌月」ボタンを押す（翌月URLへアクセスする）
        $nextMonthResponse = $this->get('/attendance/list?date=2027-01');
        $nextMonthResponse->assertStatus(200);
        $nextMonthResponse->assertSee('2027/01');
        $nextMonthResponse->assertSee('01/20(水)');
        $nextMonthResponse->assertSee('08:45');
        $nextMonthResponse->assertSee('17:45');
    }

    public function test_詳細を押下するとその日の勤怠詳細画面に遷移する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '高橋 健太',
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);
        $this->loginUser($user);

        // 2. 勤怠一覧ページを開く
        $listResponse = $this->get('/attendance/list?date=2026-12');
        $listResponse->assertStatus(200);
        $listResponse->assertSee(url('/attendance/' . $attendance->id), false);

        // 3. 「詳細」ボタンを押下する（勤怠一覧のリンクを辿り勤怠詳細画面へ遷移する）
        $routerResponse = $this->get('/attendance/' . $attendance->id);
        $routerResponse->assertRedirect(route('attendance.detail', ['id' => $attendance->id]));

        $detailResponse = $this->get('/attendance/detail/' . $attendance->id);
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('勤怠詳細');
        $detailResponse->assertSee('高橋 健太');
        $detailResponse->assertSee('12/07');
    }
}