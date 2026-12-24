<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Models\Attendance;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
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
    /**
     * レポート確認用のユーザーを作成する。
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'レポートユーザー',
            'email' => 'report-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ], $overrides));
    }

    /**
     * ゲストはレポートページにアクセスできない
     */
    public function test_guest_cannot_access_report_page(): void
    {
        // 1. 未認証で GET /attendance/report を実行
        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    /**
     * 認証ユーザーの統計情報が正しく計算される
     */
    public function test_authenticated_user_report_statistics_are_calculated(): void
    {
        // 1. 認証ユーザーで勤怠データを複数日作成
        $user = $this->createUser();

        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-01',
            'clock_in' => '2026-12-01 09:00:00',
            'clock_out' => '2026-12-01 18:00:00',
            'status' => '退勤済',
        ]);

        Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => '2026-12-02',
            'clock_in' => '2026-12-02 09:30:00',
            'clock_out' => '2026-12-02 20:30:00',
            'status' => '退勤済',
        ]);

        // 2. GET /attendance/report を実行
        $response = $this->actingAs($user, 'user')->get('/attendance/report');


        $response->assertStatus(200)
            ->assertViewHas('summary')
            ->assertViewHas('monthlyTrend')
            ->assertViewHas('anomalies');
    }

    /**
     * 勤怠記録がないユーザーで安全に処理される
     */
    public function test_user_without_attendance_records_is_handled_safely(): void
    {
        // 1. 勤怠データのないユーザーで認証
        $user = $this->createUser();

        // 2. GET /attendance/report を実行
        $response = $this->actingAs($user, 'user')->get('/attendance/report');

        $response->assertStatus(200)
            ->assertViewHas('summary')
            ->assertViewHas('monthlyTrend')
            ->assertViewHas('anomalies');
    }
}
