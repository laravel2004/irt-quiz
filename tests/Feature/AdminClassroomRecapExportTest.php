<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use App\Services\SimpleXlsxBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminClassroomRecapExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentorAndi;
    protected User $mentorBudi;
    protected User $regularAdmin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentorAndi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Andi Mentor']);
        $this->mentorBudi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Budi Mentor']);
        $this->regularAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);
        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_classrooms_index_displays_export_buttons_and_filter_modal(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Export CSV')
            ->assertSee('id="exportAttendanceModal"', false)
            ->assertSee('id="exportStartDate"', false)
            ->assertSee('id="exportEndDate"', false)
            ->assertSee(route('admin.classrooms.attendances.export'), false);
    }

    public function test_only_superadmin_can_access_classroom_recap_export(): void
    {
        $params = [
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
        ];

        $this->get(route('admin.classrooms.attendances.export', $params))
            ->assertRedirect(route('login'));

        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('admin.classrooms.attendances.export', $params))
                ->assertForbidden();
        }
    }

    public function test_export_validates_required_dates_range_and_format(): void
    {
        // Tanpa start_date & end_date -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', ['format' => 'xlsx']))
            ->assertSessionHasErrors(['start_date', 'end_date']);

        // end_date < start_date -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');

        // Format tidak valid -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('format');

        // Rentang lebih dari 366 hari -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_export_xlsx_builds_matrix_with_comma_join_green_yellow_colors_and_total_row(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);
        $classChem = Classroom::create(['name' => 'Kelas Kimia', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedChem = ClassroomSchedule::create(['classroom_id' => $classChem->id, 'mentor_id' => $this->mentorBudi->id]);

        // 2026-12-01 (Selasa):
        // - Andi: 2 kelas (Matematika & Fisika), KEDUANYA sudah presensi -> teks dipisah ", " & warna HIJAU
        // - Budi: 1 kelas (Kimia), BELUM presensi -> warna KUNING
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 19:30:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 20:45:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => null,
        ]);

        // 2026-12-02 (Rabu):
        // - Andi: 2 kelas campuran (1 sudah presensi, 1 belum presensi) -> warna KUNING, total +1
        // - Budi: kosong -> warna DEFAULT (putih)
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => '2026-12-02 19:15:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => null,
        ]);

        // 2026-12-03 (Kamis):
        // - Budi: 1 kelas sudah presensi -> warna HIJAU, total +1
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-03',
            'submitted_at' => '2026-12-03 18:00:00',
        ]);

        // Data di luar rentang filter (2026-12-05) -> TIDAK boleh masuk
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-05',
            'submitted_at' => '2026-12-05 19:00:00',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            'Rekap_Presensi_Classroom_2026-12-01_sd_2026-12-03_',
            (string) $response->headers->get('Content-Disposition')
        );

        $binary = $response->getContent();
        $stylesXml = $this->extractZipEntry($binary, 'xl/styles.xml');
        $this->assertNotNull($stylesXml);
        $this->assertStringContainsString('FFBBF7D0', $stylesXml); // Warna Hijau
        $this->assertStringContainsString('FFFEF08A', $stylesXml); // Warna Kuning

        [$rows, $merges] = $this->extractXlsxCellsAndMerges($binary);

        // Total baris: 2 header + 3 tanggal (1..3 Des) + 1 total = 6 baris
        $this->assertCount(6, $rows);
        $this->assertSame(['A1:A2', 'B1:B2', 'C1:D1', 'A6:B6'], $merges);

        // Row 1 & Row 2: Header
        $this->assertSame('Hari', $rows[0][0]['value']);
        $this->assertSame('Tanggal', $rows[0][1]['value']);
        $this->assertSame('Nama Mentor', $rows[0][2]['value']);
        $this->assertSame('Andi Mentor', $rows[1][2]['value']);
        $this->assertSame('Budi Mentor', $rows[1][3]['value']);

        // Row 3: 2026-12-01 (Selasa)
        $this->assertSame('Selasa', $rows[2][0]['value']);
        $this->assertSame('2026-12-01', $rows[2][1]['value']);
        $this->assertSame('Kelas Matematika, Kelas Fisika', $rows[2][2]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN, $rows[2][2]['style']);
        $this->assertSame('Kelas Kimia', $rows[2][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_PENDING_YELLOW, $rows[2][3]['style']);

        // Row 4: 2026-12-02 (Rabu) - Andi campuran (kuning), Budi kosong (default)
        $this->assertSame('Rabu', $rows[3][0]['value']);
        $this->assertSame('2026-12-02', $rows[3][1]['value']);
        $this->assertSame('Kelas Matematika, Kelas Fisika', $rows[3][2]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_PENDING_YELLOW, $rows[3][2]['style']);
        $this->assertSame('', $rows[3][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_DEFAULT, $rows[3][3]['style']);

        // Row 5: 2026-12-03 (Kamis) - Budi submitted (hijau)
        $this->assertSame('Kamis', $rows[4][0]['value']);
        $this->assertSame('2026-12-03', $rows[4][1]['value']);
        $this->assertSame('', $rows[4][2]['value']);
        $this->assertSame('Kelas Kimia', $rows[4][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN, $rows[4][3]['style']);

        // Row 6 (paling bawah): TOTAL PERTEMUAN -> Andi = 3 (2 di tgl 1 + 1 di tgl 2), Budi = 1 (di tgl 3)
        $this->assertSame('TOTAL PERTEMUAN', $rows[5][0]['value']);
        $this->assertSame('3', $rows[5][2]['value']);
        $this->assertSame('1', $rows[5][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_TOTAL, $rows[5][0]['style']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_TOTAL, $rows[5][2]['style']);
    }

    public function test_export_csv_builds_matching_matrix_and_total_row(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);

        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 19:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 20:00:00',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = $this->parseCsv($content);

        // 1 header + 2 tanggal + 1 TOTAL PERTEMUAN = 4 baris
        $this->assertCount(4, $rows);
        $this->assertSame(['Hari', 'Tanggal', 'Andi Mentor', 'Budi Mentor'], $rows[0]);
        $this->assertSame(['Selasa', '2026-12-01', 'Kelas Matematika, Kelas Fisika', ''], $rows[1]);
        $this->assertSame(['Rabu', '2026-12-02', '', ''], $rows[2]);
        $this->assertSame(['TOTAL PERTEMUAN', '', '2', '0'], $rows[3]);
    }

    /**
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
     * @return array{0: array<int, array<int, array{value: string, style: int}>>, 1: array<int, string>}
     */
    private function extractXlsxCellsAndMerges(string $zipBinary): array
    {
        $sheetXml = $this->extractZipEntry($zipBinary, 'xl/worksheets/sheet1.xml');
        $this->assertNotNull($sheetXml);

        $xml = simplexml_load_string($sheetXml);
        $this->assertNotFalse($xml);

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowCells = [];
            foreach ($rowNode->c as $cellNode) {
                $val = isset($cellNode->is->t)
                    ? (string) $cellNode->is->t
                    : (string) $cellNode->v;
                $rowCells[] = [
                    'value' => $val,
                    'style' => (int) ($cellNode['s'] ?? 0),
                ];
            }
            $rows[] = $rowCells;
        }

        $merges = [];
        if (isset($xml->mergeCells->mergeCell)) {
            foreach ($xml->mergeCells->mergeCell as $mergeNode) {
                $merges[] = (string) $mergeNode['ref'];
            }
        }

        return [$rows, $merges];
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
