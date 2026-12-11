<?php

namespace App\Policies;

use App\Models\AttendanceRequest;

class AttendanceRequestPolicy
{
    private function isAdmin($authUser): bool
    {
        return $authUser
            && (
                $authUser instanceof \App\Models\Admin
                || !empty($authUser->admin_status)
            );
    }

    public function view($authUser, AttendanceRequest $request): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        return (int) $request->user_id === (int) ($authUser->id ?? 0);
    }

    public function viewAny($authUser): bool
    {
        return true; // 作って壊さないため許可寄り
    }

    public function update($authUser, AttendanceRequest $request): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        // 一般ユーザー側は「更新」自体は現在の実装では基本しない想定なので
        // authorize を後で入れるなら false にできますが、ここでは壊れにくいよう許可しすぎない範囲で判定。
        return (int) $request->user_id === (int) ($authUser->id ?? 0);
    }

    /**
     * 承認（approve）系を管理者のみ許可
     */
    public function approve($authUser, AttendanceRequest $request): bool
    {
        return $this->isAdmin($authUser);
    }
}
