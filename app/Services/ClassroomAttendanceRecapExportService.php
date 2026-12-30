<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClassroomAttendanceRecapExportService
{
    private const DAY_NAMES = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function __construct(
        private readonly SimpleXlsxBuilder $xlsxBuilder
    ) {}

    /**
     * Membangun data matriks rekap presensi:
     * - Baris: seluruh tanggal dari start_date s/d end_date (ascending)
     * - Kolom: seluruh mentor (role admin_sesi, urut nama)
     * - Sel: daftar nama classroom dipisah ", " + status warna ('empty' | 'submitted' | 'pending')
     * - Total: jumlah pertemuan yang sudah presensi (submitted_at !== null) per mentor
     *
     * @return array{
     *     mentors: Collection<int, User>,
     *     rows: array<int, array{day_name: string, date: string, cells: array<int, array{text: string, status: string}>}>,
     *     totals: array<int, int>
     * }
     */
    public function buildMatrixData(string $startDate, string $endDate): array
    {
        $mentors = User::where('role', 'admin_sesi')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $attendances = ClassroomAttendance::with('classroom:id,name')
            ->whereNotNull('mentor_id')
            ->whereDate('meeting_date', '>=', $startDate)
            ->whereDate('meeting_date', '<=', $endDate)
            ->orderBy('meeting_date')
            ->orderBy('id')
            ->get();

        // Kelompokkan transaksi presensi berdasarkan [tanggal][mentor_id]
        $grouped = [];
        foreach ($attendances as $attendance) {
            if (! $attendance->meeting_date || ! $attendance->mentor_id) {
                continue;
            }

            $dateKey = $attendance->meeting_date->format('Y-m-d');
            $mentorId = (int) $attendance->mentor_id;
            $grouped[$dateKey][$mentorId][] = $attendance;
        }

        $totals = [];
        foreach ($mentors as $mentor) {
            $totals[(int) $mentor->id] = 0;
        }

        $period = CarbonPeriod::create(
            Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay(),
            Carbon::createFromFormat('Y-m-d', $endDate)->startOfDay()
        );

        $rows = [];
        foreach ($period as $date) {
            $dateKey = $date->format('Y-m-d');
            $dayName = self::DAY_NAMES[$date->dayOfWeek];
            $cells = [];

            foreach ($mentors as $mentor) {
                $mentorId = (int) $mentor->id;
                $items = $grouped[$dateKey][$mentorId] ?? [];

                if (empty($items)) {
                    $cells[$mentorId] = [
                        'text' => '',
                        'status' => 'empty',
                    ];

                    continue;
                }

                $classroomNames = [];
                $submittedCount = 0;
                $hasPending = false;

                foreach ($items as $item) {
                    $classroomNames[] = $item->classroom?->name ?? '-';
                    if ($item->isSubmitted()) {
                        $submittedCount++;
                    } else {
                        $hasPending = true;
                    }
                }

                $totals[$mentorId] += $submittedCount;

                $cells[$mentorId] = [
                    'text' => implode(', ', $classroomNames),
                    'status' => $hasPending ? 'pending' : 'submitted',
                ];
            }

            $rows[] = [
                'day_name' => $dayName,
                'date' => $dateKey,
                'cells' => $cells,
            ];
        }

        return [
            'mentors' => $mentors,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Membangun payload JSON terstruktur untuk fitur Preview Export Rekap Presensi (Excel / CSV).
     * Menggunakan buildMatrixData() sebagai single source of truth agar isi preview 100% identik dengan file export.
     *
     * @return array{
     *     format: string,
     *     start_date: string,
     *     end_date: string,
     *     summary: array{
     *         total_days: int,
     *         total_mentors: int,
     *         total_submitted_meetings: int,
     *         total_submitted_cells: int,
     *         total_pending_cells: int
     *     },
     *     mentors: array<int, array{id: int, name: string, total_meetings: int}>,
     *     rows: array<int, array{
     *         day_name: string,
     *         date: string,
     *         cells: array<int, array{mentor_id: int, text: string, status: string}>
     *     }>
     * }
     */
    public function buildPreviewPayload(string $startDate, string $endDate, string $format = 'xlsx'): array
    {
        $safeFormat = $format === 'csv' ? 'csv' : 'xlsx';
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];

        $submittedCells = 0;
        $pendingCells = 0;
        $rows = [];

        foreach ($matrix['rows'] as $row) {
            $orderedCells = [];

            foreach ($mentors as $mentor) {
                $mentorId = (int) $mentor->id;
                $cell = $row['cells'][$mentorId] ?? [
                    'text' => '',
                    'status' => 'empty',
                ];

                if ($cell['status'] === 'submitted') {
                    $submittedCells++;
                } elseif ($cell['status'] === 'pending') {
                    $pendingCells++;
                }

                $orderedCells[] = [
                    'mentor_id' => $mentorId,
                    'text' => (string) $cell['text'],
                    'status' => (string) $cell['status'],
                ];
            }

            $rows[] = [
                'day_name' => $row['day_name'],
                'date' => $row['date'],
                'cells' => $orderedCells,
            ];
        }

        $mentorPayload = [];
        foreach ($mentors as $mentor) {
            $mentorId = (int) $mentor->id;
            $mentorPayload[] = [
                'id' => $mentorId,
                'name' => (string) $mentor->name,
                'total_meetings' => (int) ($matrix['totals'][$mentorId] ?? 0),
            ];
        }

        return [
            'format' => $safeFormat,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'summary' => [
                'total_days' => count($rows),
                'total_mentors' => count($mentorPayload),
                'total_submitted_meetings' => (int) array_sum($matrix['totals']),
                'total_submitted_cells' => $submittedCells,
                'total_pending_cells' => $pendingCells,
            ],
            'mentors' => $mentorPayload,
            'rows' => $rows,
        ];
    }

    /**
     * Buat nama file download yang informatif.
     */
    public function buildFilename(string $startDate, string $endDate, string $extension): string
    {
        $timestamp = now('Asia/Jakarta')->format('Ymd_His');

        return "Rekap_Presensi_Classroom_{$startDate}_sd_{$endDate}_{$timestamp}.{$extension}";
    }

    /**
     * Export matriks rekap presensi ke format CSV (UTF-8 BOM + proteksi CSV formula injection).
     */
    public function exportCsv(string $startDate, string $endDate): StreamedResponse
    {
        $fileName = $this->buildFilename($startDate, $endDate, 'csv');
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];

        $headerRow = ['Hari', 'Tanggal'];
        foreach ($mentors as $mentor) {
            $headerRow[] = $mentor->name;
        }

        $responseHeaders = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headerRow, $matrix, $mentors) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM agar Microsoft Excel otomatis membaca UTF-8 dengan benar
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $headerRow));

            foreach ($matrix['rows'] as $row) {
                $csvRow = [
                    $row['day_name'],
                    $row['date'],
                ];

                foreach ($mentors as $mentor) {
                    $cell = $row['cells'][(int) $mentor->id] ?? ['text' => '', 'status' => 'empty'];
                    $csvRow[] = $cell['text'];
                }

                fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $csvRow));
            }

            // Baris paling bawah: TOTAL PERTEMUAN
            $totalRow = ['TOTAL PERTEMUAN', ''];
            foreach ($mentors as $mentor) {
                $totalRow[] = (int) ($matrix['totals'][(int) $mentor->id] ?? 0);
            }
            fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $totalRow));

            fclose($handle);
        }, 200, $responseHeaders);
    }

    /**
     * Export matriks rekap presensi ke format Excel (.xlsx asli) dengan warna hijau (sudah presensi),
     * kuning (ada jadwal belum presensi), header merge seperti example.xlsx, dan baris TOTAL PERTEMUAN.
     */
    public function exportXlsx(string $startDate, string $endDate): Response
    {
        $fileName = $this->buildFilename($startDate, $endDate, 'xlsx');
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];
        $mentorCount = $mentors->count();

        $gridRows = [];
        $mergeCells = ['A1:A2', 'B1:B2'];

        // Baris 1: Hari | Tanggal | Nama Mentor (merged lintas seluruh kolom mentor)
        $row1 = [
            ['value' => 'Hari', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
            ['value' => 'Tanggal', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
        ];
        if ($mentorCount > 0) {
            $row1[] = ['value' => 'Nama Mentor', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
            for ($i = 1; $i < $mentorCount; $i++) {
                $row1[] = ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
            }
            if ($mentorCount > 1) {
                $lastColLetter = $this->xlsxBuilder->columnLetter(1 + $mentorCount);
                $mergeCells[] = 'C1:'.$lastColLetter.'1';
            }
        }
        $gridRows[] = $row1;

        // Baris 2: (kosong merged) | (kosong merged) | Nama tiap mentor
        $row2 = [
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
        ];
        foreach ($mentors as $mentor) {
            $row2[] = ['value' => $mentor->name, 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
        }
        $gridRows[] = $row2;

        // Baris 3 dst.: Data setiap tanggal
        foreach ($matrix['rows'] as $row) {
            $dataRow = [
                ['value' => $row['day_name'], 'style' => SimpleXlsxBuilder::STYLE_DATE],
                ['value' => $row['date'], 'style' => SimpleXlsxBuilder::STYLE_DATE],
            ];

            foreach ($mentors as $mentor) {
                $cell = $row['cells'][(int) $mentor->id] ?? ['text' => '', 'status' => 'empty'];
                $style = match ($cell['status']) {
                    'submitted' => SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN,
                    'pending' => SimpleXlsxBuilder::STYLE_PENDING_YELLOW,
                    default => SimpleXlsxBuilder::STYLE_DEFAULT,
                };

                $dataRow[] = [
                    'value' => $cell['text'],
                    'style' => $style,
                ];
            }

            $gridRows[] = $dataRow;
        }

        // Baris paling bawah sendiri: TOTAL PERTEMUAN
        $totalRowNumber = count($gridRows) + 1;
        $totalRow = [
            ['value' => 'TOTAL PERTEMUAN', 'style' => SimpleXlsxBuilder::STYLE_TOTAL],
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_TOTAL],
        ];
        foreach ($mentors as $mentor) {
            $totalRow[] = [
                'value' => (int) ($matrix['totals'][(int) $mentor->id] ?? 0),
                'style' => SimpleXlsxBuilder::STYLE_TOTAL,
            ];
        }
        $gridRows[] = $totalRow;
        $mergeCells[] = "A{$totalRowNumber}:B{$totalRowNumber}";

        $binary = $this->xlsxBuilder->buildStyledGrid($gridRows, $mergeCells, 'Rekap Presensi');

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
     * Cegah CSV Formula Injection tanpa mengubah tanda '-' tunggal.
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
