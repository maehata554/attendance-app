<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use App\Models\Admin;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\BreakRecord;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use Tests\TestCase;

class AttendanceCorrectionRequest extends TestCase
{
    use RefreshDatabase;
    /**
     * A basic feature test example.
     */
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

    private function adminLogin(Admin $admin, string $password = 'adminpass123'): void
    {
        $this->get('/admin/login')->assertStatus(200);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => $password,
        ]);

        $response->assertRedirect(route('admin.attendance-list'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    private function createBaseAttendance(User $user): Attendance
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

    public function test_出勤時間が退勤時間より後になっている場合エラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/attendance/detail/' . $attendance->id)->assertStatus(200);

        // 3. 出勤時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/attendance/' . $attendance->id, [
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

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/attendance/detail/' . $attendance->id)->assertStatus(200);

        // 3. 休憩開始時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['18:30'],
            'new_break_out' => ['19:00'],
            'comment' => '休憩開始時刻修正',
        ]);

        $response->assertStatus(200);
        $response->assertSee('休憩開始時間が不適切な値です');
    }

    public function test_休憩終了時間が退勤時間より後になっている場合エラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/attendance/detail/' . $attendance->id)->assertStatus(200);

        // 3. 休憩終了時間を退勤時間より後に設定する / 4. 保存処理をする
        $response = $this->followingRedirects()->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['18:30'],
            'comment' => '休憩終了時刻修正',
        ]);

        $response->assertStatus(200);
        $response->assertSee('休憩終了時間が不適切な値です');
    }

    public function test_備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細ページを開く
        $this->get('/attendance/detail/' . $attendance->id)->assertStatus(200);

        // 3. 備考欄を未入力のまま保存処理をする
        $response = $this->followingRedirects()->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '',
        ]);

        $response->assertStatus(200);
        $response->assertSee('備考を記入してください');
    }

    public function test_修正申請処理が実行される(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '申請 太郎',
            'password' => Hash::make('password123'),
        ]);
        $admin = Admin::create([
            'name' => '管理者 一郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細を修正し保存処理をする
        $this->get('/attendance/detail/' . $attendance->id)->assertStatus(200);
        $this->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '08:45',
            'new_clock_out' => '17:45',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['12:45'],
            'comment' => '電車遅延のため修正申請',
        ])->assertRedirect(route('attendance.request.list'));

        $this->assertDatabaseHas('attendance_requests', [
            'attendance_id' => $attendance->id,
            'user_id' => $user->id,
            'status' => 'pending',
            'comment' => '電車遅延のため修正申請',
        ]);

        // 3. 管理者ユーザーで承認画面と申請一覧画面を確認する
        $this->post('/logout');
        $this->AdminLogin($admin);

        $attendanceRequest = AttendanceRequest::where('attendance_id', $attendance->id)->firstOrFail();

        $approveScreen = $this->get('/stamp_correction_request/approve/' . $attendanceRequest->id);
        $approveScreen->assertStatus(200);
        $approveScreen->assertSee('申請 太郎');
        $approveScreen->assertSee('08:45');
        $approveScreen->assertSee('17:45');
        $approveScreen->assertSee('電車遅延のため修正申請');

        $requestListScreen = $this->get('/stamp_correction_request/list');
        $requestListScreen->assertStatus(200);
        $requestListScreen->assertSee('承認待ち');
        $requestListScreen->assertSee('申請 太郎');
        $requestListScreen->assertSee('電車遅延のため修正申請');
    }

    public function test_承認待ちにログインユーザーが行った申請が全て表示されていること(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '申請 花子',
            'password' => Hash::make('password123'),
        ]);
        $attendance1 = $this->createBaseAttendance($user);
        $attendance2 = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-08',
            'clock_in' => Carbon::create(2026, 12, 8, 9, 0, 0),
            'clock_out' => Carbon::create(2026, 12, 8, 18, 0, 0),
            'status' => '退勤済',
        ]);
        $this->loginUser($user);

        // 2. 勤怠詳細を修正し保存処理をする（2件申請）
        $this->post('/attendance/' . $attendance1->id, [
            'new_clock_in' => '09:10',
            'new_clock_out' => '18:00',
            'comment' => '1件目の申請理由',
        ])->assertRedirect(route('attendance.request.list'));

        $this->post('/attendance/' . $attendance2->id, [
            'new_clock_in' => '09:20',
            'new_clock_out' => '18:00',
            'comment' => '2件目の申請理由',
        ])->assertRedirect(route('attendance.request.list'));

        // 3. 申請一覧画面を確認する
        $response = $this->get('/stamp_correction_request/list');
        $response->assertStatus(200);
        $response->assertSee('承認待ち');
        $response->assertSee('1件目の申請理由');
        $response->assertSee('2件目の申請理由');
    }

    public function test_承認済みに管理者が承認した修正申請が全て表示されている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '承認 テストユーザー',
            'password' => Hash::make('password123'),
        ]);
        $admin = Admin::create([
            'name' => '管理者 次郎',
            'email' => 'admin2@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細を修正し保存処理をする
        $this->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '09:05',
            'new_clock_out' => '18:05',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '承認される申請理由',
        ])->assertRedirect(route('attendance.request.list'));

        $attendanceRequest = AttendanceRequest::where('attendance_id', $attendance->id)->firstOrFail();

        // 管理者が承認処理を実行
        $this->post('/logout');
        $this->adminLogin($admin);
        $this->post('/stamp_correction_request/approve/' . $attendanceRequest->id)
            ->assertRedirect(route('attendance.request.list'));

        $this->post('/admin/logout');
        $this->loginUser($user);

        // 3. 申請一覧画面を開く / 4. 管理者が承認した修正申請が全て表示されていることを確認
        $response = $this->get('/stamp_correction_request/list');
        $response->assertStatus(200);
        $response->assertSee('承認済み');
        $response->assertSee('承認される申請理由');
    }

    public function test_各申請の詳細を押下すると勤怠詳細画面に遷移する(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 15, 0, 0));

        // 1. 勤怠情報が登録されたユーザーにログインする
        $user = User::factory()->create([
            'name' => '詳細遷移 ユーザー',
            'password' => Hash::make('password123'),
        ]);
        $attendance = $this->createBaseAttendance($user);
        $this->loginUser($user);

        // 2. 勤怠詳細を修正し保存処理をする
        $this->post('/attendance/' . $attendance->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:30',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '詳細画面遷移確認用の申請',
        ])->assertRedirect(route('attendance.request.list'));

        $attendanceRequest = AttendanceRequest::where('attendance_id', $attendance->id)->firstOrFail();

        // 3. 申請一覧画面を開く
        $listResponse = $this->get('/stamp_correction_request/list');
        $listResponse->assertStatus(200);
        $listResponse->assertSee(url('/application/' . $attendanceRequest->id), false);

        // 4. 「詳細」ボタンを押す（/application/{id} 経由で勤怠詳細画面へ遷移）
        $redirectResponse = $this->get('/application/' . $attendanceRequest->id);
        $redirectResponse->assertRedirect(route('attendance.detail', ['id' => $attendance->id]));

        $detailResponse = $this->get('/attendance/detail/' . $attendance->id);
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('勤怠詳細');
        $detailResponse->assertSee('詳細遷移 ユーザー');
        $detailResponse->assertSee('12/07');
    }
}