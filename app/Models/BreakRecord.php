<?php

namespace App\Models;
use App\Models\BreakRequest;
use App\Models\Attendance;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class BreakRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'attendance_id',
        'break_in',
        'break_out',
    ];

    protected $casts = [
        'break_in' => 'datetime',
        'break_out' => 'datetime',
    ];


    public function breakRequest(): HasMany
    {
        return $this->hasMany(BreakRequest::class, 'break_record_id');
    }

    public function attendance():BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
