<?php

namespace App\Console\Commands;

use App\Services\ClassroomAttendanceGeneratorService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateDailyClassroomAttendancesCommand extends Command
{
    protected $signature = 'classroom:generate-daily-attendances {--date= : Tanggal target format YYYY-MM-DD (default: hari ini WIB)}';

    protected $description = 'Generate transaksi absensi pertemuan harian untuk seluruh classroom yang terjadwal pada hari tersebut';

    public function handle(ClassroomAttendanceGeneratorService $generator): int
    {
        $dateOption = $this->option('date');
        $targetDate = $dateOption
            ? Carbon::createFromFormat('Y-m-d', $dateOption, 'Asia/Jakarta')
            : now('Asia/Jakarta');

        $result = $generator->generateForDate($targetDate);

        $this->info("Generate absensi tanggal {$result['date']} ({$result['day_column']}): {$result['generated']} baru dibuat, {$result['skipped']} sudah ada.");

        return Command::SUCCESS;
    }
}
