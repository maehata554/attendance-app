<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserAttendanceStatusTest extends TestCase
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

    public function test_勤務外のユーザーでログインし勤怠打刻画面を開くと勤務外と表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0));

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $this->loginUser($user);

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('勤務外');
    }

    public function test_出勤中のユーザーでログインし勤怠打刻画面を開くとステータスが出勤中と表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 30, 0));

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

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('出勤中');
    }

    public function test_休憩中のユーザーでログインし勤怠打刻画面を開くとステータスが休憩中と表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 15, 0));

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => today(),
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'status' => '休憩中',
        ]);
        $attendance->breakRecord()->create([
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
        ]);
        $this->loginUser($user);

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('休憩中');
    }

    public function test_退勤済のユーザーでログインし勤怠打刻画面を開くとステータスが退勤済と表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 18, 10, 0));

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

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('退勤済');
    }
}
