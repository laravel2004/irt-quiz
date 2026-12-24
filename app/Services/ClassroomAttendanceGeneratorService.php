<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ClassroomAttendanceGeneratorService
{
    /**
     * Generate transaksi absensi untuk semua classroom aktif yang terjadwal pada tanggal tertentu.
     * Hanya men-generate jika kolom hari (is_sunday .. is_saturday) bernilai true
     * dan kuota total_meetings belum habis (NULL atau > 0).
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
     * Generate transaksi absensi untuk 1 jadwal pada tanggal tertentu (idempotent & atomic).
     * - Jika classroom memiliki total_meetings === 0 (kuota habis), tidak men-generate dan mengembalikan false.
     * - Jika berhasil membuat transaksi baru dan total_meetings !== null, otomatis mengurangi total_meetings sebesar 1.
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

        try {
            return DB::transaction(function () use ($schedule, $dateString): bool {
                // Lock row classroom agar pengecekan kuota & decrement aman dari race condition
                $lockedClassroom = Classroom::where('id', $schedule->classroom_id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedClassroom || ! $lockedClassroom->is_active) {
                    return false;
                }

                // Jika kuota pertemuan diatur (tidak null) dan sudah habis (<= 0), jangan generate
                if ($lockedClassroom->total_meetings !== null && $lockedClassroom->total_meetings <= 0) {
                    return false;
                }

                $alreadyExists = ClassroomAttendance::where('schedule_id', $schedule->id)
                    ->whereDate('meeting_date', $dateString)
                    ->exists();

                if ($alreadyExists) {
                    return false;
                }

                // Prioritaskan mentor_id pada schedule; jika kosong, fallback ke Mentor Utama (is_priority = true)
                $mentorId = $schedule->mentor_id;
                if (! $mentorId) {
                    $primaryMentor = $lockedClassroom->priorityMentors()->first();
                    $mentorId = $primaryMentor?->id;
                }

                ClassroomAttendance::create([
                    'schedule_id' => $schedule->id,
                    'classroom_id' => $schedule->classroom_id,
                    'mentor_id' => $mentorId,
                    'meeting_date' => $dateString,
                    'start_time' => $schedule->formattedStartTime(),
                    'end_time' => $schedule->formattedEndTime(),
                ]);

                // Kurangi kuota pertemuan sebanyak 1 secara atomic jika total_meetings diatur
                if ($lockedClassroom->total_meetings !== null) {
                    $lockedClassroom->decrement('total_meetings', 1);
                }

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
