<?php

namespace App\Policies;

use App\Models\Attendance;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;


class AttendanceRecordPolicy
{
    private function isAdmin(Authenticatable $user): bool
    {
        if (Auth::guard('admin')->check()) {
            return true;
        }

        return (bool) ($user->admin_status ?? false);
    }

    public function update(Authenticatable $user, Attendance $attendance): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return (int) $user->getAuthIdentifier() === (int) $attendance->user_id;
    }

    public function delete(Authenticatable $user, Attendance $attendance): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return (int) $user->getAuthIdentifier() === (int) $attendance->user_id;
    }
}