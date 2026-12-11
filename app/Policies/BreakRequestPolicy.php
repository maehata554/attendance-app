<?php

namespace App\Policies;

use App\Models\BreakRequest;

class BreakRequestPolicy
{
    private function isAdmin($authUser): bool
    {
        return $authUser
            && (
                $authUser instanceof \App\Models\Admin
                || !empty($authUser->admin_status)
            );
    }

    public function view($authUser, BreakRequest $breakRequest): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        return (int) $breakRequest->user_id === (int) ($authUser->id ?? 0);
    }

    public function viewAny($authUser): bool
    {
        return true;
    }

    public function create($authUser, $attendance = null): bool
    {
        // 休憩申請作成は一般ユーザーが行う想定
        return !$this->isAdmin($authUser);
    }

    public function update($authUser, BreakRequest $breakRequest): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        return (int) $breakRequest->user_id === (int) ($authUser->id ?? 0);
    }
    public function delete($authUser, BreakRequest $breakRequest): bool
    {
        if ($this->isAdmin($authUser)) {
            return true;
        }

        return (int) $breakRequest->user_id === (int) ($authUser->id ?? 0);
    }
}
