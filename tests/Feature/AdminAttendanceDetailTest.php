<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use Tests\TestCase;
use App\Models\Admin;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakRecord;

class AdminAttendanceDetailTest extends TestCase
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

        $response = $this->followingRedirects()->post('/admin/login', [
            'email' => $admin->email,
            'password' => $password,
        ]);

        $response->assertStatus(200);
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    private function createAttendance(User $user): Attendance
    {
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

        return $attendance;
    }

    public function test_勤怠詳細画面に表示されるデータが選択したものになっている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'name' => '対象 スタッフ',
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createAttendance($user);

        // 2. 勤怠詳細ページを開く
        $response = $this->get('/admin/attendance/' . $attendance->id);

        $response->assertStatus(200);
        $response->assertSee('勤怠詳細');
        $response->assertSee('value="対象 スタッフ"', false);
        $response->assertSee('value="2026"', false);
        $response->assertSee('value="12/07"', false);
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertSee('value="12:00"', false);
        $response->assertSee('value="13:00"', false);
    }

    public function test_出勤時間が退勤時間より後になっている場合エラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createAttendance($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/admin/attendance/' . $attendance->id)->assertStatus(200);

        // 3. 出勤時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/admin/attendance/' . $attendance->id, [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '出勤時刻修正',
        ]);

        $response->assertStatus(200);
        $response->assertSee('出勤時間もしくは退勤時間が不適切な値です');
    }

    public function test_休憩開始時間が退勤時間より後になっている場合エラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createAttendance($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/admin/attendance/' . $attendance->id)->assertStatus(200);

        // 3. 休憩開始時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/admin/attendance/' . $attendance->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['18:30'],
            'new_break_out' => ['19:00'],
            'comment' => '休憩開始時刻修正',
        ]);

        $response->assertStatus(200);
        $response->assertSee('休憩時間が不適切な値です');
    }

    public function test_休憩終了時間が退勤時間より後になっている場合エラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createAttendance($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/admin/attendance/' . $attendance->id)->assertStatus(200);

        // 3. 休憩終了時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/admin/attendance/' . $attendance->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['18:30'],
            'comment' => '休憩終了時刻修正',
        ]);

        $response->assertStatus(200);
        $response->assertSee('休憩時間もしくは退勤時間が不適切な値です');
    }

    public function test_備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 管理者ユーザーにログインする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createAttendance($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/admin/attendance/' . $attendance->id)->assertStatus(200);

        // 3. 備考欄を未入力のまま保存処理をする
        $response = $this->followingRedirects()->post('/admin/attendance/' . $attendance->id, [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '',
        ]);

        $response->assertStatus(200);
        $response->assertSee('備考を記入してください');
    }
}
