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
        'start_time',
        'end_time',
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

    /**
     * Mengembalikan start_time milik transaksi absensi (HH:MM) jika tersimpan langsung pada transaksi.
     */
    public function formattedStartTime(): ?string
    {
        if (! $this->start_time) {
            return null;
        }

        return substr((string) $this->start_time, 0, 5);
    }

    /**
     * Mengembalikan end_time milik transaksi absensi (HH:MM) jika tersimpan langsung pada transaksi.
     */
    public function formattedEndTime(): ?string
    {
        if (! $this->end_time) {
            return null;
        }

        return substr((string) $this->end_time, 0, 5);
    }

    /**
     * Jam mulai efektif transaksi: prioritas jam transaksi sendiri, fallback ke master jadwal classroom.
     */
    public function effectiveStartTime(): ?string
    {
        if ($this->start_time !== null) {
            return $this->formattedStartTime();
        }

        return $this->schedule?->formattedStartTime();
    }

    /**
     * Jam selesai efektif transaksi: jika transaksi punya start_time sendiri gunakan end_time transaksi,
     * selain itu fallback ke master jadwal classroom.
     */
    public function effectiveEndTime(): ?string
    {
        if ($this->start_time !== null) {
            return $this->formattedEndTime();
        }

        return $this->schedule?->formattedEndTime();
    }

    /**
     * Label rentang jam efektif untuk ditampilkan di UI (misal "19:00 - 20:30 WIB" atau "19:00 WIB").
     */
    public function effectiveTimeRange(): ?string
    {
        $start = $this->effectiveStartTime();
        $end = $this->effectiveEndTime();

        if ($start && $end) {
            return "{$start} - {$end} WIB";
        }

        if ($start) {
            return "{$start} WIB";
        }

        return null;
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
