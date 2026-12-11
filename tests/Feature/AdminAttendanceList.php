<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Attendance;
use App\Models\BreakRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAttendancelist extends TestCase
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

    private function loginAdmin(Admin $admin, string $password = 'adminpass123'): void
    {
        $this->get('/admin/login')->assertStatus(200);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => $password,
        ]);

        $response->assertRedirect(route('admin.attendance-list'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_その日になされた全ユーザーの勤怠情報が正確に確認できる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $userA = User::factory()->create([
            'name' => 'スタッフ A',
            'email' => 'user-a@example.com',
            'password' => Hash::make('password123'),
        ]);
        $userB = User::factory()->create([
            'name' => 'スタッフ B',
            'email' => 'user-b@example.com',
            'password' => Hash::make('password123'),
        ]);

        $attendanceA = Attendance::create([
            'user_id' => $userA->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);
        BreakRecord::create([
            'attendance_id' => $attendanceA->id,
            'break_in' => Carbon::create(2026, 12, 7, 12, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 13, 0, 0),
        ]);

        $attendanceB = Attendance::create([
            'user_id' => $userB->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 10, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 19, 0, 0),
            'status' => '退勤済',
        ]);
        BreakRecord::create([
            'attendance_id' => $attendanceB->id,
            'break_in' => Carbon::create(2026, 12, 7, 13, 0, 0),
            'break_out' => Carbon::create(2026, 12, 7, 13, 30, 0),
        ]);

        // 2. 勤怠一覧画面を開く
        $response = $this->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('スタッフ A');
        $response->assertSee('09:00');
        $response->assertSee('18:00');
        $response->assertSee('1:00');
        $response->assertSee('8:00');

        $response->assertSee('スタッフ B');
        $response->assertSee('10:00');
        $response->assertSee('19:00');
        $response->assertSee('0:30');
        $response->assertSee('8:30');
    }

    public function test_遷移した際に現在の日付が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        // 2. 勤怠一覧画面を開く
        $response = $this->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026年12月07日の勤怠');
        $response->assertSee('2026/12/07');
    }

    public function test_前日を押下した時に前の日の勤怠情報が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'name' => '前日 スタッフ',
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-06',
            'clock_in' => Carbon::create(2026, 12, 6, 8, 30, 0),
            'clock_out' => Carbon::create(2026, 12, 6, 17, 30, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠一覧画面を開く
        $listResponse = $this->get('/admin/attendance/list');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('href="?date=2026-12-06"', false);

        // 3. 「前日」ボタンを押す
        $prevResponse = $this->get('/admin/attendance/list?date=2026-12-06');

        $prevResponse->assertStatus(200);
        $prevResponse->assertSee('2026年12月06日の勤怠');
        $prevResponse->assertSee('2026/12/06');
        $prevResponse->assertSee('前日 スタッフ');
        $prevResponse->assertSee('08:30');
        $prevResponse->assertSee('17:30');
    }

    public function test_翌日を押下した時に次の日の勤怠情報が表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'name' => '翌日 スタッフ',
            'password' => Hash::make('password123'),
        ]);
        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-08',
            'clock_in' => Carbon::create(2026, 12, 8, 9, 15, 0),
            'clock_out' => Carbon::create(2026, 12, 8, 18, 15, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠一覧画面を開く
        $listResponse = $this->get('/admin/attendance/list');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('href="?date=2026-12-08"', false);

        // 3. 「翌日」ボタンを押す
        $nextResponse = $this->get('/admin/attendance/list?date=2026-12-08');

        $nextResponse->assertStatus(200);
        $nextResponse->assertSee('2026年12月08日の勤怠');
        $nextResponse->assertSee('2026/12/08');
        $nextResponse->assertSee('翌日 スタッフ');
        $nextResponse->assertSee('09:15');
        $nextResponse->assertSee('18:15');
    }
}
