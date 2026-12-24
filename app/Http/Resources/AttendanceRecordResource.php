<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'date' => $this->attendance_date
                ? Carbon::parse($this->attendance_date)->format('Y-m-d')
                : null,
            'clock_in' => $this->clock_in
                ? Carbon::parse($this->clock_in)->format('H:i:s')
                : null,
            'clock_out' => $this->clock_out
                ? Carbon::parse($this->clock_out)->format('H:i:s')
                : null,
            'status' => $this->status,
            'comment' => $this->comment,
            'user' => $this->whenLoaded('user', fn() => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'breaks' => $this->whenLoaded('breakRecord', fn() => $this->breakRecord->map(fn($b) => [
                'id' => $b->id,
                'break_in' => $b->break_in ? Carbon::parse($b->break_in)->format('H:i:s') : null,
                'break_out' => $b->break_out ? Carbon::parse($b->break_out)->format('H:i:s') : null,
            ])->values()),
            'correction_requests' => $this->whenLoaded('attendanceRequests', fn() => $this->attendanceRequests->map(fn($req) => [
                'id' => $req->id,
                'status' => $req->status,
                'requested_clock_in' => $req->requested_clock_in ? Carbon::parse($req->requested_clock_in)->format('H:i:s') : null,
                'requested_clock_out' => $req->requested_clock_out ? Carbon::parse($req->requested_clock_out)->format('H:i:s') : null,
                'comment' => $req->comment,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}