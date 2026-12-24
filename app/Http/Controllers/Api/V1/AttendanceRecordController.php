<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AttendanceRecordController extends Controller
{
    /**
     * GET /api/v1/attendance-records
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = Attendance::query()->orderByDesc('attendance_date')->orderByDesc('id');

        if (! empty($validated['user_id'])) {
            $query->where('user_id', (int) $validated['user_id']);
        }

        if (! empty($validated['date'])) {
            $query->whereDate('attendance_date', $validated['date']);
        } elseif (! empty($validated['month'])) {
            $monthStart = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth()->toDateString();
            $monthEnd = Carbon::createFromFormat('Y-m', $validated['month'])->endOfMonth()->toDateString();
            $query->whereBetween('attendance_date', [$monthStart, $monthEnd]);
        }

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $query->paginate($perPage);

        return AttendanceRecordResource::collection($paginator);
    }

    /**
     * GET /api/v1/attendance-records/{attendanceRecord}
     */
    public function show(int|string $attendanceRecord): JsonResponse|AttendanceRecordResource
    {
        $record = Attendance::with(['user', 'breakRecord', 'attendanceRequests'])
            ->find($attendanceRecord);

        if (! $record) {
            return response()->json([
                'error' => '勤怠情報が見つかりませんでした。',
            ], 404);
        }

        return new AttendanceRecordResource($record);
    }

    /**
     * POST /api/v1/attendance-records
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        $dateStr = $validated['date'];
        $clockIn = Carbon::parse("{$dateStr} {$validated['clock_in']}");
        $clockOut = ! empty($validated['clock_out'])
            ? Carbon::parse("{$dateStr} {$validated['clock_out']}")
            : null;

        $record = Attendance::create([
            'user_id' => $user->id,
            'attendance_date' => $dateStr,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'status' => $clockOut ? '退勤済' : '出勤中',
            'comment' => $validated['comment'] ?? null,
        ]);

        return (new AttendanceRecordResource($record))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT / PATCH /api/v1/attendance-records/{attendanceRecord}
     */
    public function update(UpdateAttendanceRecordRequest $request, int|string $attendanceRecord): JsonResponse|AttendanceRecordResource
    {
        $record = Attendance::find($attendanceRecord);

        if (! $record) {
            return response()->json([
                'error' => '勤怠情報が見つかりませんでした。',
            ], 404);
        }

        $this->authorize('update', $record);

        $validated = $request->validated();

        DB::transaction(function () use ($record, $validated): void {
            $targetDateStr = $validated['date'] ?? Carbon::parse($record->attendance_date)->toDateString();

            $updates = [];

            if (array_key_exists('date', $validated)) {
                $updates['attendance_date'] = $validated['date'];
            }

            if (array_key_exists('clock_in', $validated)) {
                $updates['clock_in'] = Carbon::parse("{$targetDateStr} {$validated['clock_in']}");
            }

            if (array_key_exists('clock_out', $validated)) {
                $updates['clock_out'] = ! is_null($validated['clock_out'])
                    ? Carbon::parse("{$targetDateStr} {$validated['clock_out']}")
                    : null;
            }

            if (array_key_exists('comment', $validated)) {
                $updates['comment'] = $validated['comment'];
            }

            if (! empty($updates)) {
                $record->update($updates);
            }
        });

        return new AttendanceRecordResource($record->fresh());
    }

    /**
     * DELETE /api/v1/attendance-records/{attendanceRecord}
     */
    public function destroy(int|string $attendanceRecord): JsonResponse
    {
        $record = Attendance::find($attendanceRecord);

        if (! $record) {
            return response()->json([
                'error' => '勤怠情報が見つかりませんでした。',
            ], 404);
        }

        $this->authorize('delete', $record);

        DB::transaction(function () use ($record): void {
            $record->breakRecord()->delete();
            $record->attendanceRequests()->delete();
            $record->delete();
        });

        return response()->json(null, 204);
    }
}
