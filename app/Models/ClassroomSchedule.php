<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassroomSchedule extends Model
{
    use HasFactory;

    protected $table = 'classroom_schedules';

    protected $fillable = [
        'classroom_id',
        'mentor_id',
        'is_sunday',
        'is_monday',
        'is_tuesday',
        'is_wednesday',
        'is_thursday',
        'is_friday',
        'is_saturday',
    ];

    protected $casts = [
        'is_sunday' => 'boolean',
        'is_monday' => 'boolean',
        'is_tuesday' => 'boolean',
        'is_wednesday' => 'boolean',
        'is_thursday' => 'boolean',
        'is_friday' => 'boolean',
        'is_saturday' => 'boolean',
    ];

    public const DAY_COLUMN_MAP = [
        0 => 'is_sunday',
        1 => 'is_monday',
        2 => 'is_tuesday',
        3 => 'is_wednesday',
        4 => 'is_thursday',
        5 => 'is_friday',
        6 => 'is_saturday',
    ];

    public const DAY_LABELS = [
        'is_sunday' => 'Minggu',
        'is_monday' => 'Senin',
        'is_tuesday' => 'Selasa',
        'is_wednesday' => 'Rabu',
        'is_thursday' => 'Kamis',
        'is_friday' => 'Jumat',
        'is_saturday' => 'Sabtu',
    ];

    public static function columnForDate(CarbonInterface $date): string
    {
        return self::DAY_COLUMN_MAP[$date->dayOfWeek];
    }

    public function isScheduledForDate(CarbonInterface $date): bool
    {
        $column = self::columnForDate($date);

        return (bool) $this->{$column};
    }

    /**
     * Mengembalikan array label hari yang aktif, misal ['Senin', 'Rabu', 'Jumat'].
     */
    public function activeDaysLabels(): array
    {
        $labels = [];
        foreach (self::DAY_LABELS as $column => $label) {
            if ($this->{$column}) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClassroomAttendance::class, 'schedule_id');
    }
}
