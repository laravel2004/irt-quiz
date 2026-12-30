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
        'start_time',
        'end_time',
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

    /**
     * Menormalisasi input jam dari request/form:
     * - null / string kosong -> null
     * - format valid HH:MM:SS (misal 19:00:00) -> HH:MM (19:00)
     * - string lain (termasuk format tidak valid) -> dikembalikan apa adanya agar tertangkap validasi.
     */
    public static function normalizeTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $trimmed) === 1) {
            return substr($trimmed, 0, 5);
        }

        return $trimmed;
    }

    /**
     * Mengembalikan start_time dalam format HH:MM (kompatibel dengan <input type="time"> di MySQL & SQLite).
     */
    public function formattedStartTime(): ?string
    {
        if (! $this->start_time) {
            return null;
        }

        return substr((string) $this->start_time, 0, 5);
    }

    /**
     * Mengembalikan end_time dalam format HH:MM (kompatibel dengan <input type="time"> di MySQL & SQLite).
     */
    public function formattedEndTime(): ?string
    {
        if (! $this->end_time) {
            return null;
        }

        return substr((string) $this->end_time, 0, 5);
    }

    /**
     * Mengembalikan label rentang jam untuk ditampilkan di UI, misal:
     * - "19:00 - 20:30 WIB" (jika keduanya terisi)
     * - "19:00 WIB" (jika hanya start_time yang terisi)
     * - null (jika keduanya kosong)
     */
    public function formattedTimeRange(): ?string
    {
        $start = $this->formattedStartTime();
        $end = $this->formattedEndTime();

        if ($start && $end) {
            return "{$start} - {$end} WIB";
        }

        if ($start) {
            return "{$start} WIB";
        }

        return null;
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function dayMentors(): HasMany
    {
        return $this->hasMany(ClassroomScheduleDayMentor::class, 'schedule_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClassroomAttendance::class, 'schedule_id');
    }

    /**
     * Mengembalikan mentor_id yang terdaftar pada hari tertentu (0 = Minggu .. 6 = Sabtu),
     * atau null jika belum diatur secara spesifik pada hari tersebut.
     */
    public function mentorIdForDay(int $dayOfWeek): ?int
    {
        if ($this->relationLoaded('dayMentors')) {
            $record = $this->dayMentors->firstWhere('day_of_week', $dayOfWeek);

            return $record?->mentor_id !== null ? (int) $record->mentor_id : null;
        }

        $mentorId = $this->dayMentors()
            ->where('day_of_week', $dayOfWeek)
            ->value('mentor_id');

        return $mentorId !== null ? (int) $mentorId : null;
    }

    /**
     * Mengembalikan mentor_id yang terdaftar untuk tanggal tertentu berdasarkan dayOfWeek-nya.
     */
    public function mentorIdForDate(CarbonInterface $date): ?int
    {
        return $this->mentorIdForDay($date->dayOfWeek);
    }

    /**
     * Mengembalikan peta [day_of_week => mentor_id] untuk memudahkan rendering form Blade.
     *
     * @return array<int, int>
     */
    public function dayMentorsMap(): array
    {
        $collection = $this->relationLoaded('dayMentors')
            ? $this->dayMentors
            : $this->dayMentors()->get();

        $map = [];
        foreach ($collection as $item) {
            if ($item->mentor_id !== null) {
                $map[(int) $item->day_of_week] = (int) $item->mentor_id;
            }
        }

        return $map;
    }
}
