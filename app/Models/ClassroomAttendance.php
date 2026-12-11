<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomAttendance extends Model
{
    use HasFactory;

    protected $table = 'classroom_attendances';

    protected $fillable = [
        'schedule_id',
        'classroom_id',
        'mentor_id',
        'meeting_date',
        'screenshoot_zoom',
        'file_materi',
        'link_materi',
        'link_record_zoom',
        'submitted_at',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'submitted_at' => 'datetime',
    ];

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClassroomSchedule::class, 'schedule_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
