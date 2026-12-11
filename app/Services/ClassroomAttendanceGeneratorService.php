<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

class ClassroomAttendanceGeneratorService
{
    /**
     * Generate transaksi absensi untuk semua classroom aktif yang terjadwal pada tanggal tertentu.
     * Hanya men-generate jika kolom hari (is_sunday .. is_saturday) bernilai true.
     *
     * @return array{date: string, day_column: string, generated: int, skipped: int}
     */
    public function generateForDate(?CarbonInterface $date = null): array
    {
        $targetDate = ($date ? Carbon::instance($date) : now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $dayColumn = ClassroomSchedule::columnForDate($targetDate);
        $dateString = $targetDate->toDateString();

        $schedules = ClassroomSchedule::with(['classroom.priorityMentors'])
            ->where($dayColumn, true)
            ->whereHas('classroom', fn ($q) => $q->where('is_active', true))
            ->get();

        $generated = 0;
        $skipped = 0;

        foreach ($schedules as $schedule) {
            $created = $this->generateForSchedule($schedule, $targetDate);
            if ($created) {
                $generated++;
            } else {
                $skipped++;
            }
        }

        return [
            'date' => $dateString,
            'day_column' => $dayColumn,
            'generated' => $generated,
            'skipped' => $skipped,
        ];
    }

    /**
     * Generate transaksi absensi untuk 1 jadwal pada tanggal tertentu (idempotent).
     * Mengembalikan true jika baru dibuat, false jika sudah ada atau hari tidak aktif.
     */
    public function generateForSchedule(ClassroomSchedule $schedule, ?CarbonInterface $date = null): bool
    {
        $targetDate = ($date ? Carbon::instance($date) : now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');

        if (! $schedule->isScheduledForDate($targetDate)) {
            return false;
        }

        if (! $schedule->classroom || ! $schedule->classroom->is_active) {
            return false;
        }

        $dateString = $targetDate->toDateString();

        $alreadyExists = ClassroomAttendance::where('schedule_id', $schedule->id)
            ->whereDate('meeting_date', $dateString)
            ->exists();

        if ($alreadyExists) {
            return false;
        }

        // Prioritaskan mentor_id pada schedule; jika kosong, fallback ke Mentor Utama (is_priority = true)
        $mentorId = $schedule->mentor_id;
        if (! $mentorId) {
            $primaryMentor = $schedule->classroom->priorityMentors()->first();
            $mentorId = $primaryMentor?->id;
        }

        try {
            ClassroomAttendance::create([
                'schedule_id' => $schedule->id,
                'classroom_id' => $schedule->classroom_id,
                'mentor_id' => $mentorId,
                'meeting_date' => $dateString,
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
