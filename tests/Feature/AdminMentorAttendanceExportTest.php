<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMentorAttendanceExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $mentor;

    protected User $otherMentor;

    protected User $basicUser;

    protected Classroom $classroomA;

    protected Classroom $classroomB;

    protected ClassroomSchedule $scheduleA;

    protected ClassroomSchedule $scheduleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Budi']);
        $this->otherMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Lain']);
        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Ani']);

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika & IPA', 'is_active' => true]);
        $this->classroomB = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);

        $this->classroomA->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroomB->mentors()->attach($this->mentor->id, ['is_priority' => false]);

        $this->scheduleA = ClassroomSchedule::create([
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'is_monday' => true,
        ]);
        $this->scheduleB = ClassroomSchedule::create([
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'is_wednesday' => true,
        ]);
    }

    public function test_only_superadmin_can_export_and_non_admin_sesi_target_returns_404(): void
    {
        // Guest diarahkan ke login
        $this->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'csv']))
            ->assertRedirect(route('login'));

        // Role admin_sesi dan basic -> 403 Forbidden
        $this->actingAs($this->mentor)
            ->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'csv']))
            ->assertForbidden();

        $this->actingAs($this->basicUser)
            ->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'xlsx']))
            ->assertForbidden();

        // Target user bukan admin_sesi -> 404 Not Found
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', ['id' => $this->basicUser->id, 'format' => 'csv']))
            ->assertNotFound();
    }

    public function test_export_validates_format_and_date_range(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'pdf',
            ]))
            ->assertSessionHasErrors('format');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-10',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_attendances_page_renders_export_links_preserving_active_filters_without_page(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'classroom_id' => $this->classroomA->id,
                'status' => 'submitted',
                'page' => 2,
            ]));

        $response->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Export CSV');

        $expectedXlsxUrl = route('admin.participants.attendances.export', [
            'id' => $this->mentor->id,
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'classroom_id' => $this->classroomA->id,
            'status' => 'submitted',
        ]);
        $expectedCsvUrl = route('admin.participants.attendances.export', [
            'id' => $this->mentor->id,
            'format' => 'csv',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'classroom_id' => $this->classroomA->id,
            'status' => 'submitted',
        ]);

        $response->assertSee($expectedXlsxUrl)
            ->assertSee($expectedCsvUrl);

        // Pastikan link export tidak mengandung parameter page=2
        $html = $response->getContent();
        $this->assertStringNotContainsString('/attendances/export?format=xlsx&amp;start_date=2026-12-01&amp;end_date=2026-12-31&amp;classroom_id='.$this->classroomA->id.'&amp;status=submitted&amp;page=2', $html);
    }

    public function test_export_csv_returns_all_rows_without_pagination_and_includes_all_available_links(): void
    {
        // Buat 20 baris presensi (> batas pagination 15) untuk mentor ini
        for ($day = 1; $day <= 20; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $isSubmitted = $day % 2 === 0;

            ClassroomAttendance::create([
                'schedule_id' => $this->scheduleA->id,
                'classroom_id' => $this->classroomA->id,
                'mentor_id' => $this->mentor->id,
                'meeting_date' => $date,
                'screenshoot_zoom' => $isSubmitted ? "attendances/zoom/zoom-{$day}.png" : null,
                'file_materi' => $isSubmitted ? "attendances/materi/materi-{$day}.pdf" : null,
                'link_materi' => $isSubmitted ? "https://drive.google.com/materi-{$day}" : null,
                'link_record_zoom' => $isSubmitted ? "https://zoom.us/rec/{$day}" : null,
                'submitted_at' => $isSubmitted ? "{$date} 10:30:00" : null,
            ]);
        }

        // Data milik mentor lain tidak boleh ikut ter-export
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->otherMentor->id,
            'meeting_date' => '2026-11-25',
            'link_materi' => 'https://drive.google.com/other-mentor',
            'submitted_at' => '2026-11-25 11:00:00',
        ]);

        // Kirim parameter page=2 untuk memastikan pagination benar-benar diabaikan saat export
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'csv',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', (string) $response->headers->get('Content-Disposition'));

        $rawCsv = $response->streamedContent();
        // Cek UTF-8 BOM
        $this->assertStringStartsWith("\xEF\xBB\xBF", $rawCsv);

        $rows = $this->parseCsv($rawCsv);

        // 1 header + 20 baris data (tidak terpotong pagination 15)
        $this->assertCount(21, $rows);
        $this->assertSame([
            'No',
            'Tanggal Pertemuan',
            'Classroom',
            'Status',
            'Waktu Absen',
            'Link Screenshot Zoom',
            'Link File Materi',
            'Link Materi',
            'Link Record Zoom',
        ], $rows[0]);

        // Urut terbaru paling atas -> baris pertama adalah 2026-11-20 (Sudah Absen, lengkap 4 link)
        $this->assertSame('1', $rows[1][0]);
        $this->assertSame('2026-11-20', $rows[1][1]);
        $this->assertSame('Kelas Matematika & IPA', $rows[1][2]);
        $this->assertSame('Sudah Absen', $rows[1][3]);
        $this->assertSame('2026-11-20 10:30 WIB', $rows[1][4]);
        $this->assertStringEndsWith('/storage/attendances/zoom/zoom-20.png', $rows[1][5]);
        $this->assertStringEndsWith('/storage/attendances/materi/materi-20.pdf', $rows[1][6]);
        $this->assertSame('https://drive.google.com/materi-20', $rows[1][7]);
        $this->assertSame('https://zoom.us/rec/20', $rows[1][8]);

        // Baris kedua adalah 2026-11-19 (Belum Absen -> semua link '-')
        $this->assertSame('2', $rows[2][0]);
        $this->assertSame('2026-11-19', $rows[2][1]);
        $this->assertSame('Belum Absen', $rows[2][3]);
        $this->assertSame('-', $rows[2][4]);
        $this->assertSame('-', $rows[2][5]);
        $this->assertSame('-', $rows[2][6]);
        $this->assertSame('-', $rows[2][7]);
        $this->assertSame('-', $rows[2][8]);

        // Baris terakhir adalah 2026-11-01
        $this->assertSame('20', $rows[20][0]);
        $this->assertSame('2026-11-01', $rows[20][1]);

        // Data mentor lain tidak ikut masuk
        $this->assertStringNotContainsString('other-mentor', $rawCsv);
    }

    public function test_export_xlsx_returns_valid_workbook_and_respects_all_filters(): void
    {
        // 1. Cocok dengan semua filter (2026-12-10, classroomA, submitted)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'screenshoot_zoom' => 'attendances/zoom/dec10.png',
            'file_materi' => 'attendances/materi/dec10.pdf',
            'link_materi' => 'https://drive.google.com/file?id=10&usp=sharing',
            'link_record_zoom' => 'https://zoom.us/rec/dec10',
            'submitted_at' => '2026-12-10 09:15:00',
        ]);

        // 2. Tidak cocok: di luar rentang tanggal
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-01',
            'link_materi' => 'https://drive.google.com/dec01',
            'submitted_at' => '2026-12-01 09:15:00',
        ]);

        // 3. Tidak cocok: classroom berbeda
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-12',
            'link_materi' => 'https://drive.google.com/dec12-fisika',
            'submitted_at' => '2026-12-12 09:15:00',
        ]);

        // 4. Tidak cocok: status pending
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-14',
            'submitted_at' => null,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
                'start_date' => '2026-12-05',
                'end_date' => '2026-12-15',
                'classroom_id' => $this->classroomA->id,
                'status' => 'submitted',
            ]));

        $response->assertOk();
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));

        $binary = $response->getContent();
        // Cek signature ZIP valid (PK\x03\x04)
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4));

        $rows = $this->extractXlsxRows($binary);

        // 1 header + 1 baris data yang lolos semua filter
        $this->assertCount(2, $rows);
        $this->assertSame('Tanggal Pertemuan', $rows[0][1]);
        $this->assertSame('1', $rows[1][0]);
        $this->assertSame('2026-12-10', $rows[1][1]);
        $this->assertSame('Kelas Matematika & IPA', $rows[1][2]);
        $this->assertSame('Sudah Absen', $rows[1][3]);
        $this->assertSame('2026-12-10 09:15 WIB', $rows[1][4]);
        $this->assertStringEndsWith('/storage/attendances/zoom/dec10.png', $rows[1][5]);
        $this->assertStringEndsWith('/storage/attendances/materi/dec10.pdf', $rows[1][6]);
        $this->assertSame('https://drive.google.com/file?id=10&usp=sharing', $rows[1][7]);
        $this->assertSame('https://zoom.us/rec/dec10', $rows[1][8]);
    }

    public function test_export_xlsx_returns_all_rows_without_pagination(): void
    {
        for ($day = 1; $day <= 18; $day++) {
            ClassroomAttendance::create([
                'schedule_id' => $this->scheduleA->id,
                'classroom_id' => $this->classroomA->id,
                'mentor_id' => $this->mentor->id,
                'meeting_date' => sprintf('2026-10-%02d', $day),
                'submitted_at' => null,
            ]);
        }

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
            ]));

        $response->assertOk();
        $rows = $this->extractXlsxRows($response->getContent());

        // 1 header + 18 data (tidak terpotong 15)
        $this->assertCount(19, $rows);
        $this->assertSame('2026-10-18', $rows[1][1]);
        $this->assertSame('2026-10-01', $rows[18][1]);
    }

    public function test_export_with_zero_matching_rows_still_downloads_valid_header_only_file(): void
    {
        $csvResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'csv',
            ]));

        $csvResponse->assertOk();
        $csvRows = $this->parseCsv($csvResponse->streamedContent());
        $this->assertCount(1, $csvRows);

        $xlsxResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
            ]));

        $xlsxResponse->assertOk();
        $xlsxRows = $this->extractXlsxRows($xlsxResponse->getContent());
        $this->assertCount(1, $xlsxRows);
    }

    /**
     * Helper parsing CSV string (menghapus UTF-8 BOM terlebih dahulu).
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $csvContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $clean);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Helper pure-PHP untuk membaca baris sel dari xl/worksheets/sheet1.xml di dalam binary .xlsx
     * tanpa bergantung pada ekstensi PHP ext-zip.
     *
     * @return array<int, array<int, string>>
     */
    private function extractXlsxRows(string $zipBinary): array
    {
        $sheetXml = $this->extractZipEntry($zipBinary, 'xl/worksheets/sheet1.xml');
        $this->assertNotNull($sheetXml, 'File xl/worksheets/sheet1.xml tidak ditemukan di dalam arsip .xlsx.');

        $xml = simplexml_load_string($sheetXml);
        $this->assertNotFalse($xml, 'XML worksheet di dalam .xlsx tidak valid.');

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowValues = [];
            foreach ($rowNode->c as $cellNode) {
                $rowValues[] = isset($cellNode->is->t)
                    ? (string) $cellNode->is->t
                    : (string) $cellNode->v;
            }
            $rows[] = $rowValues;
        }

        return $rows;
    }

    private function extractZipEntry(string $zipBinary, string $targetName): ?string
    {
        $pos = 0;
        $len = strlen($zipBinary);

        while ($pos + 30 <= $len && substr($zipBinary, $pos, 4) === "PK\x03\x04") {
            $hdr = unpack(
                'vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen',
                substr($zipBinary, $pos + 4, 26)
            );
            $name = substr($zipBinary, $pos + 30, $hdr['namelen']);
            $dataStart = $pos + 30 + $hdr['namelen'] + $hdr['extralen'];
            $raw = substr($zipBinary, $dataStart, $hdr['csize']);

            if ($name === $targetName) {
                return $hdr['method'] === 8 ? gzinflate($raw) : $raw;
            }

            $pos = $dataStart + $hdr['csize'];
        }

        return null;
    }
}
