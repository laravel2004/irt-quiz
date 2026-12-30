<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomScheduleDayMentor extends Model
{
    use HasFactory;

    protected $table = 'classroom_schedule_day_mentors';

    protected $fillable = [
        'schedule_id',
        'day_of_week',
        'mentor_id',
    ];

    protected $casts = [
        'schedule_id' => 'integer',
        'day_of_week' => 'integer',
        'mentor_id' => 'integer',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClassroomSchedule::class, 'schedule_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
