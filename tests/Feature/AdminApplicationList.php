<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use App\Models\Admin;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakRecord;
use App\Models\AttendanceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

use Tests\TestCase;

class AdminApplicationList extends TestCase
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

    private function createAttendanceRequest(
        User $user,
        string $date,
        string $status,
        string $comment,
        string $requestedIn = '09:00',
        string $requestedOut = '18:00'
    ): AttendanceRequest {
        $attendance = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => $date,
            'clock_in' => Carbon::parse("{$date} 09:00:00"),
            'clock_out' => Carbon::parse("{$date} 18:00:00"),
            'status' => '退勤済',
        ]);

        BreakRecord::create([
            'attendance_id' => $attendance->id,
            'break_in' => Carbon::parse("{$date} 12:00:00"),
            'break_out' => Carbon::parse("{$date} 13:00:00"),
        ]);

        return AttendanceRequest::create([
            'attendance_id' => $attendance->id,
            'user_id' => $user->id,
            'attendance_date' => $date,
            'requested_clock_in' => Carbon::parse("{$date} {$requestedIn}:00"),
            'requested_clock_out' => Carbon::parse("{$date} {$requestedOut}:00"),
            'clock_in' => Carbon::parse("{$date} 09:00:00"),
            'clock_out' => Carbon::parse("{$date} 18:00:00"),
            'status' => $status,
            'comment' => $comment,
        ]);
    }

    private function extractTabHtml(string $html, string $tabId): string
    {
        $pattern = '/<div class="tab__content" id="' . preg_quote($tabId, '/') . '">(.*?)<\/div>\s*(?:<div class="tab__content"|<\/div>)/s';

        if (preg_match($pattern, $html, $matches)) {
            return $matches[1];
        }

        $this->fail("タブ #{$tabId} のHTMLを取得できませんでした。");
    }

    public function test_承認待ちの修正申請が全て表示されている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 0, 0));

        // 1. 管理者ユーザーにログインをする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $userA = User::factory()->create([
            'name' => '申請ユーザー A',
            'password' => Hash::make('password123'),
        ]);
        $userB = User::factory()->create([
            'name' => '申請ユーザー B',
            'password' => Hash::make('password123'),
        ]);

        $pendingA = $this->createAttendanceRequest(
            $userA,
            '2026-12-07',
            'pending',
            'ユーザーAの未承認申請'
        );
        $pendingB = $this->createAttendanceRequest(
            $userB,
            '2026-12-08',
            'pending',
            'ユーザーBの未承認申請'
        );
        $approvedC = $this->createAttendanceRequest(
            $userA,
            '2026-12-06',
            'approved',
            'ユーザーAの承認済み申請'
        );

        // 2. 修正申請一覧ページを開き、承認待ちのタブを開く
        $response = $this->get('/stamp_correction_request/list');

        $response->assertStatus(200);

        $pendingTabHtml = $this->extractTabHtml($response->getContent(), 'content1');
        $this->assertStringContainsString('承認待ち', $pendingTabHtml);
        $this->assertStringContainsString('申請ユーザー A', $pendingTabHtml);
        $this->assertStringContainsString('ユーザーAの未承認申請', $pendingTabHtml);
        $this->assertStringContainsString(url('/stamp_correction_request/approve/' . $pendingA->id), $pendingTabHtml);

        $this->assertStringContainsString('申請ユーザー B', $pendingTabHtml);
        $this->assertStringContainsString('ユーザーBの未承認申請', $pendingTabHtml);
        $this->assertStringContainsString(url('/stamp_correction_request/approve/' . $pendingB->id), $pendingTabHtml);

        $this->assertStringNotContainsString('ユーザーAの承認済み申請', $pendingTabHtml);
        $this->assertNotNull($approvedC);
    }

    public function test_承認済みの修正申請が全て表示されている(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 0, 0));

        // 1. 管理者ユーザーにログインをする
        $admin = Admin::create([
            'name' => '管理者 太郎',
            'email' => 'admin@example.com',
            'password' => Hash::make('adminpass123'),
        ]);
        $this->loginAdmin($admin);

        $userA = User::factory()->create([
            'name' => '承認ユーザー A',
            'password' => Hash::make('password123'),
        ]);
        $userB = User::factory()->create([
            'name' => '承認ユーザー B',
            'password' => Hash::make('password123'),
        ]);

        $approvedA = $this->createAttendanceRequest(
            $userA,
            '2026-12-05',
            'approved',
            'ユーザーAの承認済み理由'
        );
        $approvedB = $this->createAttendanceRequest(
            $userB,
            '2026-12-06',
            'approved',
            'ユーザーBの承認済み理由'
        );
        $this->createAttendanceRequest(
            $userA,
            '2026-12-08',
            'pending',
            'ユーザーAの承認待ち理由'
        );

        // 2. 修正申請一覧ページを開き、承認済みのタブを開く
        $response = $this->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $approvedTabHtml = $this->extractTabHtml($response->getContent(), 'content2');
        $this->assertStringContainsString('承認済み', $approvedTabHtml);
        $this->assertStringContainsString('承認ユーザー A', $approvedTabHtml);
        $this->assertStringContainsString('ユーザーAの承認済み理由', $approvedTabHtml);
        $this->assertStringContainsString(url('/stamp_correction_request/approve/' . $approvedA->id), $approvedTabHtml);

        $this->assertStringContainsString('承認ユーザー B', $approvedTabHtml);
        $this->assertStringContainsString('ユーザーBの承認済み理由', $approvedTabHtml);
        $this->assertStringContainsString(url('/stamp_correction_request/approve/' . $approvedB->id), $approvedTabHtml);

        $this->assertStringNotContainsString('ユーザーAの承認待ち理由', $approvedTabHtml);
    }
}