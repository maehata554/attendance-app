<?php

namespace App\Policies;

use App\Models\Attendance;

class AttendancePolicy
{
    private function isAdmin($authUser): bool
    {
        return $authUser
            && (
                $authUser instanceof \App\Models\Admin
                || !empty($authUser->admin_status)
            );
    }

    public function view($authUser, Attendance $attendance): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        return (int) $attendance->user_id === (int) ($authUser->id ?? 0);
    }

    public function update($authUser, Attendance $attendance): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        // ユーザーは自分の勤怠のみ更新可能（既存仕様に合わせて厳しめにしない）
        return (int) $attendance->user_id === (int) ($authUser->id ?? 0);
    }

    public function viewAny($authUser): bool
    {
        // authorize() を将来追加しても、ユーザーは自分の一覧だけにしたい場合はここで制御可能
        // 今回は「作って壊さない」優先なので、許可寄りにします。
        return true;
    }
}
