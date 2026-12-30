<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminClassroomRecapPreviewTest extends TestCase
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

    public function test_classrooms_index_displays_preview_redirect_button_and_no_inline_modal_preview(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('id="previewExportBtn"', false)
            ->assertSee('openExportAttendancePreview()', false)
            ->assertSee(route('admin.classrooms.attendances.preview'), false)
            ->assertDontSee('id="exportPreviewSection"', false)
            ->assertDontSee('id="exportPreviewTable"', false);
    }

    public function test_only_superadmin_can_access_classroom_recap_preview(): void
    {
        $params = [
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
        ];

        // Guest -> redirect ke halaman login
        $this->get(route('admin.classrooms.attendances.preview', $params))
            ->assertRedirect(route('login'));

        // Role selain superadmin -> 403 Forbidden (baik HTML maupun JSON)
        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();

            $this->actingAs($user)
                ->getJson(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();
        }
    }

    public function test_preview_validates_invalid_parameters_for_both_html_and_json(): void
    {
        // 1. HTML request -> session validation errors
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', ['format' => 'xlsx']))
            ->assertSessionHasErrors(['start_date', 'end_date']);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('format');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertSessionHasErrors('end_date');

        // 2. JSON request -> 422 JSON response
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);
    }

    public function test_preview_renders_dedicated_html_page_for_xlsx_and_csv_and_preserves_return_page(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);
        $classChem = Classroom::create(['name' => 'Kelas Kimia', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedChem = ClassroomSchedule::create(['classroom_id' => $classChem->id, 'mentor_id' => $this->mentorBudi->id]);

        // 2026-12-01 (Selasa): Andi 2 kelas submitted, Budi 1 kelas pending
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

        // 1. Halaman HTML Mode Excel (xlsx) dengan return_page=2
        $expectedBackUrl = route('admin.classrooms.index', ['page' => 2]);
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
                'return_page' => 2,
            ]))
            ->assertOk()
            ->assertSee('Preview Rekap Presensi Classroom')
            ->assertSee('Kembali ke Daftar Classroom')
            ->assertSee('href="'.$expectedBackUrl.'"', false)
            ->assertSee('class="preview-matrix-table mode-xlsx"', false)
            ->assertSee('Nama Mentor')
            ->assertSee('Andi Mentor')
            ->assertSee('Budi Mentor')
            ->assertSee('Kelas Matematika, Kelas Fisika')
            ->assertSee('Kelas Kimia')
            ->assertSee('cell-submitted', false)
            ->assertSee('cell-pending', false)
            ->assertSee('TOTAL PERTEMUAN')
            ->assertSee('id="previewDownloadXlsxBtn"', false)
            ->assertSee('id="previewDownloadCsvBtn"', false);

        // 2. Halaman HTML Mode CSV (csv)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertSee('class="preview-matrix-table mode-csv"', false)
            ->assertSee('CSV (.csv — Teks Polos)')
            ->assertSee('Kelas Matematika, Kelas Fisika')
            ->assertSee('TOTAL PERTEMUAN');

        // 3. Backward-compatibility response JSON
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.summary.total_days', 2)
            ->assertJsonPath('data.summary.total_mentors', 2)
            ->assertJsonPath('data.summary.total_submitted_meetings', 2)
            ->assertJsonPath('data.rows.0.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.0.cells.0.status', 'submitted')
            ->assertJsonPath('data.rows.0.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.0.cells.1.status', 'pending');
    }

    public function test_preview_handles_zero_mentors_gracefully_for_html_and_json(): void
    {
        User::where('role', 'admin_sesi')->delete();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertSee('Belum ada mentor (Admin Sesi) yang terdaftar.');

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.summary.total_mentors', 0)
            ->assertJsonCount(0, 'data.mentors');
    }
}
