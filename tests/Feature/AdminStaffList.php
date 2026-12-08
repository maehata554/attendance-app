<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use App\Models\Admin;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;

use Tests\TestCase;

class AdminStaffList extends TestCase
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

    public function test_管理者ユーザーが全一般ユーザーの氏名、メールアドレスを確認できる(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者でログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user1 = User::factory()->create([
            'name' => '一般 ユーザー1',
            'email' => 'user1@example.com',
            'password' => Hash::make('password123'),
        ]);
        $user2 = User::factory()->create([
            'name' => '一般 ユーザー2',
            'email' => 'user2@example.com',
            'password' => Hash::make('password123'),
        ]);

        // 2. スタッフ一覧ページを開く
        $response = $this->get('/admin/staff/list');

        $response->assertStatus(200);
        $response->assertSee('スタッフ一覧');
        $response->assertSee($user1->name);
        $response->assertSee($user1->email);
        $response->assertSee($user2->name);
        $response->assertSee($user2->email);
    }

    public function test_ユーザーの勤怠情報が正しく表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));

        // 1. 管理者ユーザーでログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'name' => '月次 ユーザー',
            'email' => 'monthly@example.com',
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
            'break_out' => Carbon::create(2026, 12, 7, 13, 0, 0),
        ]);

        // 2. 選択したユーザーの勤怠一覧ページを開く
        $response = $this->get('/admin/attendance/staff/' . $user->id);

        $response->assertStatus(200);
        $response->assertSee('月次 ユーザーさんの勤怠');
        $response->assertSee('2026/12/07');
        $response->assertSee('09:00');
        $response->assertSee('18:00');
        $response->assertSee('1:00');
        $response->assertSee('8:00');
    }

    public function test_前月を押下した時に表示月の前月の情報が表示される(): void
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
            'name' => '前月 ユーザー',
            'password' => Hash::make('password123'),
        ]);

        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-11-15',
            'clock_in' => Carbon::create(2026, 11, 15, 9, 30, 0),
            'clock_out' => Carbon::create(2026, 11, 15, 18, 30, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠一覧ページを開く
        $listResponse = $this->get('/admin/attendance/staff/' . $user->id);
        $listResponse->assertStatus(200);
        $listResponse->assertSee('href="?date=2026-11"', false);

        // 3. 「前月」ボタンを押す
        $prevMonthResponse = $this->get('/admin/attendance/staff/' . $user->id . '?date=2026-11');

        $prevMonthResponse->assertStatus(200);
        $prevMonthResponse->assertSee('2026/11');
        $prevMonthResponse->assertSee('2026/11/15');
        $prevMonthResponse->assertSee('09:30');
        $prevMonthResponse->assertSee('18:30');
    }

    public function test_翌月を押下した時に表示月の翌月の情報が表示される(): void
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
            'name' => '翌月 ユーザー',
            'password' => Hash::make('password123'),
        ]);

        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2027-01-20',
            'clock_in' => Carbon::create(2027, 1, 20, 8, 45, 0),
            'clock_out' => Carbon::create(2027, 1, 20, 17, 45, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠一覧ページを開く
        $listResponse = $this->get('/admin/attendance/staff/' . $user->id);
        $listResponse->assertStatus(200);
        $listResponse->assertSee('href="?date=2027-01"', false);

        // 3. 「翌月」ボタンを押す
        $nextMonthResponse = $this->get('/admin/attendance/staff/' . $user->id . '?date=2027-01');

        $nextMonthResponse->assertStatus(200);
        $nextMonthResponse->assertSee('2027/01');
        $nextMonthResponse->assertSee('2027/01/20');
        $nextMonthResponse->assertSee('08:45');
        $nextMonthResponse->assertSee('17:45');
    }

    public function test_詳細を押下するとその日の勤怠詳細画面に遷移する(): void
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
            'name' => '詳細遷移 スタッフ',
            'password' => Hash::make('password123'),
        ]);

        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-07',
            'clock_in' => Carbon::create(2026, 12, 7, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 7, 18, 0, 0),
            'status' => '退勤済',
        ]);

        // 2. 勤怠一覧ページを開く
        $listResponse = $this->get('/admin/attendance/staff/' . $user->id);
        $listResponse->assertStatus(200);
        $listResponse->assertSee(url('/attendance/' . $attendance->id), false);

        // 3. 「詳細」ボタンを押す
        $redirectResponse = $this->get('/attendance/' . $attendance->id);
        $redirectResponse->assertRedirect(route('admin.attendance.show', ['id' => $attendance->id]));

        $detailResponse = $this->get('/admin/attendance/' . $attendance->id);
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('勤怠詳細');
        $detailResponse->assertSee('value="詳細遷移 スタッフ"', false);
        $detailResponse->assertSee('value="12/07"', false);
        $detailResponse->assertSee('value="09:00"', false);
        $detailResponse->assertSee('value="18:00"', false);
    }
}
