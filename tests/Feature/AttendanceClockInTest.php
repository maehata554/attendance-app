<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceClockInTest extends TestCase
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

    public function test_出勤ボタンが正しく機能する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0));

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $this->loginUser($user);

        // 2. 画面に「出勤」ボタンが表示されていることを確認する
        $screen = $this->get('/attendance');
        $screen->assertStatus(200);
        $screen->assertSee('出勤');
        $screen->assertSee('value="clock_in"', false);

        // 3. 出勤の処理を行う
        $postRes = $this->post('/attendance', ['action' => 'clock_in']);
        $postRes->assertRedirect('/attendance');

        $afterScreen = $this->get('/attendance');
        $afterScreen->assertStatus(200);
        $afterScreen->assertSee('出勤中');
    }

    public function test_出勤は一日一回のみできる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 18, 5, 0));

        // 1. ステータスが退勤済であるユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);
        $this->loginUser($user);

        // 2. 勤務ボタンが表示されないことを確認する
        $response = $this->get('/attendance');
        $response->assertStatus(200);
        $response->assertDontSee('value="clock_in"', false);
    }

    public function test_出勤時刻が勤怠一覧画面で確認できる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 12, 0));

        // 1. ステータスが勤務外のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $this->loginUser($user);

        // 2. 出勤の処理を行う
        $this->post('/attendance', ['action' => 'clock_in'])->assertRedirect('/attendance');

        // 3. 勤怠一覧画面から出勤の日付・時刻を確認する
        $listResponse = $this->get('/attendance/list?date=2026-12');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('12/07(月)');
        $listResponse->assertSee('09:12');
    }

    public function test_休憩ボタンが正しく機能する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0, 0));

        // 1. ステータスが出勤中のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 画面に「休憩入」ボタンが表示されていることを確認する
        $screen = $this->get('/attendance');
        $screen->assertStatus(200);
        $screen->assertSee('休憩入');
        $screen->assertSee('value="break_in"', false);

        // 3. 休憩の処理を行う
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');

        $afterScreen = $this->get('/attendance');
        $afterScreen->assertStatus(200);
        $afterScreen->assertSee('休憩中');
    }

    public function test_休憩は１日に何回でもできる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0, 0));

        // 1. ステータスが出勤中であるユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 休憩入と休憩戻の処理を行う
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 30, 0));
        $this->post('/attendance', ['action' => 'break_out'])->assertRedirect('/attendance');

        // 3. 「休憩入」ボタンが表示されることを確認する
        $screen = $this->get('/attendance');
        $screen->assertStatus(200);
        $screen->assertSee('value="break_in"', false);
    }

    public function test_休憩戻ボタンが正しく機能する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0, 0));

        // 1. ステータスが出勤中のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 休憩入の処理を行う
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');
        $this->get('/attendance')->assertSee('休憩戻')->assertSee('value="break_out"', false);

        // 3. 休憩戻の処理を行う
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 45, 0));
        $this->post('/attendance', ['action' => 'break_out'])->assertRedirect('/attendance');

        $afterScreen = $this->get('/attendance');
        $afterScreen->assertStatus(200);
        $afterScreen->assertSee('出勤中');
    }

    public function test_休憩入戻は１日に何回でもできる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0, 0));

        // 1. ステータスが出勤中であるユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 休憩入と休憩戻の処理を行い、再度休憩入の処理を行う
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 30, 0));
        $this->post('/attendance', ['action' => 'break_out'])->assertRedirect('/attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');

        // 3. 「休憩戻」ボタンが表示されることを確認する
        $screen = $this->get('/attendance');
        $screen->assertStatus(200);
        $screen->assertSee('value="break_out"', false);
    }

    public function test_休憩時刻が勤怠一覧で確認できる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 0, 0));

        // 1. ステータスが勤務中のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 休憩入と休憩戻の処理を行う
        $this->post('/attendance', ['action' => 'break_in'])->assertRedirect('/attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 45, 0));
        $this->post('/attendance', ['action' => 'break_out'])->assertRedirect('/attendance');

        // 3. 勤怠一覧画面から休憩の日付・時間を確認する
        $listResponse = $this->get('/attendance/list?date=2026-12');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('12/07(月)');
        $listResponse->assertSee('0:45');
    }

    public function test_退勤ボタンが正しく機能する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 18, 0, 0));

        // 1. ステータスが出勤中のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '出勤中',
        ]);
        $this->loginUser($user);

        // 2. 画面に「退勤」ボタンが表示されていることを確認する
        $screen = $this->get('/attendance');
        $screen->assertStatus(200);
        $screen->assertSee('退勤');
        $screen->assertSee('value="clock_out"', false);

        // 3. 退勤の処理を行う
        $this->post('/attendance', ['action' => 'clock_out'])->assertRedirect('/attendance');

        $afterScreen = $this->get('/attendance');
        $afterScreen->assertStatus(200);
        $afterScreen->assertSee('退勤済');
    }

    public function test_退勤時刻が勤怠一覧で確認できる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0));

        // 1. ステータスが勤務外のユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $this->loginUser($user);

        // 2. 出勤と退勤の処理を行う
        $this->post('/attendance', ['action' => 'clock_in'])->assertRedirect('/attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 7, 18, 15, 0));
        $this->post('/attendance', ['action' => 'clock_out'])->assertRedirect('/attendance');

        // 3. 勤怠一覧画面から退勤の日付・時刻を確認する
        $listResponse = $this->get('/attendance/list?date=2026-12');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('12/07(月)');
        $listResponse->assertSee('18:15');
    }
}
