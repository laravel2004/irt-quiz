<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MentorAttendanceExportService
{
    public function __construct(
        private readonly SimpleXlsxBuilder $xlsxBuilder
    ) {}

    /**
     * Daftar header kolom yang digunakan oleh CSV dan Excel.
     *
     * @return array<int, string>
     */
    public function headers(): array
    {
        return [
            'No',
            'Tanggal Pertemuan',
            'Classroom',
            'Status',
            'Waktu Absen',
            'Link Screenshot Zoom',
            'Link File Materi',
            'Link Materi',
            'Link Record Zoom',
        ];
    }

    /**
     * Mapping koleksi ClassroomAttendance menjadi baris siap export.
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @return array<int, array<int, string|int>>
     */
    public function mapRows(Collection $attendances): array
    {
        $rows = [];

        foreach ($attendances->values() as $index => $attendance) {
            $isSubmitted = $attendance->isSubmitted();

            $zoomUrl = ($isSubmitted && ! empty($attendance->screenshoot_zoom))
                ? asset('storage/'.ltrim($attendance->screenshoot_zoom, '/'))
                : '-';

            $fileMateriUrl = ($isSubmitted && ! empty($attendance->file_materi))
                ? asset('storage/'.ltrim($attendance->file_materi, '/'))
                : '-';

            $linkMateri = ($isSubmitted && ! empty($attendance->link_materi))
                ? $attendance->link_materi
                : '-';

            $linkRecordZoom = ($isSubmitted && ! empty($attendance->link_record_zoom))
                ? $attendance->link_record_zoom
                : '-';

            $rows[] = [
                $index + 1,
                $attendance->meeting_date ? $attendance->meeting_date->format('Y-m-d') : '-',
                $attendance->classroom?->name ?? '-',
                $isSubmitted ? 'Sudah Absen' : 'Belum Absen',
                $isSubmitted && $attendance->submitted_at
                    ? $attendance->submitted_at->format('Y-m-d H:i').' WIB'
                    : '-',
                $zoomUrl,
                $fileMateriUrl,
                $linkMateri,
                $linkRecordZoom,
            ];
        }

        return $rows;
    }

    /**
     * Buat nama file download yang aman dan informatif.
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildFilename(User $mentor, array $filters, string $extension): string
    {
        $slugName = Str::slug($mentor->name, '_');
        if ($slugName === '') {
            $slugName = 'mentor_'.$mentor->id;
        }

        $dateSuffix = '';
        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $dateSuffix = '_'.$filters['start_date'].'_sd_'.$filters['end_date'];
        } elseif (! empty($filters['start_date'])) {
            $dateSuffix = '_dari_'.$filters['start_date'];
        } elseif (! empty($filters['end_date'])) {
            $dateSuffix = '_sd_'.$filters['end_date'];
        }

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');

        return "Presensi_Mentor_{$slugName}{$dateSuffix}_{$timestamp}.{$extension}";
    }

    /**
     * Export data presensi dalam format CSV (dengan UTF-8 BOM & proteksi formula injection).
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(User $mentor, Collection $attendances, array $filters = []): StreamedResponse
    {
        $fileName = $this->buildFilename($mentor, $filters, 'csv');
        $headers = $this->headers();
        $rows = $this->mapRows($attendances);

        $responseHeaders = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM agar Microsoft Excel otomatis membaca encoding UTF-8 dengan benar
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                $sanitizedRow = array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row);
                fputcsv($handle, $sanitizedRow);
            }

            fclose($handle);
        }, 200, $responseHeaders);
    }

    /**
     * Export data presensi dalam format Excel (.xlsx asli / OOXML).
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @param  array<string, mixed>  $filters
     */
    public function exportXlsx(User $mentor, Collection $attendances, array $filters = []): Response
    {
        $fileName = $this->buildFilename($mentor, $filters, 'xlsx');
        $headers = $this->headers();
        $rows = $this->mapRows($attendances);

        $binary = $this->xlsxBuilder->build($headers, $rows, 'Presensi Mentor');

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Content-Length' => (string) strlen($binary),
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    /**
     * Cegah CSV Formula Injection tanpa mengubah tanda '-' tunggal (placeholder kosong).
     */
    private function sanitizeCsvCell(string|int|float|null $value): string
    {
        $text = (string) ($value ?? '');

        if ($text === '' || $text === '-') {
            return $text;
        }

        $firstChar = $text[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
