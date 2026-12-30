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

    public function test_classrooms_index_displays_preview_button_container_and_endpoint_in_export_modal(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('id="previewExportBtn"', false)
            ->assertSee('id="exportPreviewSection"', false)
            ->assertSee('id="exportPreviewTable"', false)
            ->assertSee(route('admin.classrooms.attendances.preview'), false);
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

        // Role selain superadmin -> 403 Forbidden
        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->getJson(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();
        }
    }

    public function test_preview_returns_json_422_for_invalid_parameters(): void
    {
        // Tanpa start_date & end_date
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', ['format' => 'xlsx']))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message', 'data' => ['start_date', 'end_date']]);

        // end_date < start_date
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);

        // Format tidak valid
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['format']]);

        // Rentang lebih dari 366 hari
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);
    }

    public function test_preview_returns_accurate_matrix_payload_matching_export_logic(): void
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

        // 2026-12-02 (Rabu): Andi campuran (1 submitted + 1 pending -> status pending, total +1), Budi kosong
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

        // 2026-12-03 (Kamis): Budi 1 kelas submitted
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-03',
            'submitted_at' => '2026-12-03 18:00:00',
        ]);

        // Data di luar rentang (2026-12-05) -> tidak boleh ikut terhitung
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-05',
            'submitted_at' => '2026-12-05 19:00:00',
        ]);

        // 1. Mode Excel (xlsx)
        $response = $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]));

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.start_date', '2026-12-01')
            ->assertJsonPath('data.end_date', '2026-12-03')
            ->assertJsonPath('data.summary.total_days', 3)
            ->assertJsonPath('data.summary.total_mentors', 2)
            ->assertJsonPath('data.summary.total_submitted_meetings', 4)
            ->assertJsonPath('data.summary.total_submitted_cells', 2)
            ->assertJsonPath('data.summary.total_pending_cells', 2)
            ->assertJsonPath('data.mentors.0.name', 'Andi Mentor')
            ->assertJsonPath('data.mentors.0.total_meetings', 3)
            ->assertJsonPath('data.mentors.1.name', 'Budi Mentor')
            ->assertJsonPath('data.mentors.1.total_meetings', 1)
            // Baris 1: 2026-12-01 (Selasa)
            ->assertJsonPath('data.rows.0.day_name', 'Selasa')
            ->assertJsonPath('data.rows.0.date', '2026-12-01')
            ->assertJsonPath('data.rows.0.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.0.cells.0.status', 'submitted')
            ->assertJsonPath('data.rows.0.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.0.cells.1.status', 'pending')
            // Baris 2: 2026-12-02 (Rabu)
            ->assertJsonPath('data.rows.1.day_name', 'Rabu')
            ->assertJsonPath('data.rows.1.date', '2026-12-02')
            ->assertJsonPath('data.rows.1.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.1.cells.0.status', 'pending')
            ->assertJsonPath('data.rows.1.cells.1.text', '')
            ->assertJsonPath('data.rows.1.cells.1.status', 'empty')
            // Baris 3: 2026-12-03 (Kamis)
            ->assertJsonPath('data.rows.2.day_name', 'Kamis')
            ->assertJsonPath('data.rows.2.date', '2026-12-03')
            ->assertJsonPath('data.rows.2.cells.0.text', '')
            ->assertJsonPath('data.rows.2.cells.0.status', 'empty')
            ->assertJsonPath('data.rows.2.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.2.cells.1.status', 'submitted');

        // 2. Mode CSV & default format (tanpa parameter format -> xlsx)
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]))
            ->assertOk()
            ->assertJsonPath('data.format', 'csv')
            ->assertJsonPath('data.summary.total_submitted_meetings', 4);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-01',
            ]))
            ->assertOk()
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.summary.total_days', 1);
    }

    public function test_preview_handles_zero_mentors_gracefully(): void
    {
        User::where('role', 'admin_sesi')->delete();

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.summary.total_days', 2)
            ->assertJsonPath('data.summary.total_mentors', 0)
            ->assertJsonPath('data.summary.total_submitted_meetings', 0)
            ->assertJsonCount(0, 'data.mentors')
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonCount(0, 'data.rows.0.cells');
    }
}
