<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMentorAttendanceHistoryTest extends TestCase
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

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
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

    public function test_participants_page_shows_presensi_action_only_for_admin_sesi(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('admin.participants.index'));

        $response->assertOk()
            ->assertSee(route('admin.participants.attendances', $this->mentor->id), false)
            ->assertDontSee(route('admin.participants.attendances', $this->basicUser->id), false)
            ->assertDontSee(route('admin.participants.attendances', $this->superAdmin->id), false);
    }

    public function test_only_superadmin_can_access_and_non_admin_sesi_target_returns_404(): void
    {
        $this->actingAs($this->mentor)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertForbidden();

        $this->actingAs($this->basicUser)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertForbidden();

        // Target user bukan admin_sesi -> 404
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', $this->basicUser->id))
            ->assertNotFound();
    }

    public function test_mentor_attendance_history_shows_all_classrooms_newest_first_and_filters_by_date_range(): void
    {
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-01',
            'link_materi' => 'https://drive.google.com/dec-01',
            'submitted_at' => '2026-12-01 10:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'link_materi' => 'https://drive.google.com/dec-10',
            'submitted_at' => '2026-12-10 10:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-20',
            'submitted_at' => null,
        ]);
        // Presensi milik mentor lain -> tidak boleh muncul
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->otherMentor->id,
            'meeting_date' => '2026-12-15',
            'submitted_at' => '2026-12-15 10:00:00',
        ]);

        // 1. Tanpa filter: tampil semua classroom milik mentor, urut terbaru paling atas (20 -> 10 -> 01)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertOk()
            ->assertSee('Kelas Matematika')
            ->assertSee('Kelas Fisika')
            ->assertSeeInOrder(['20 Dec 2026', '10 Dec 2026', '01 Dec 2026'])
            ->assertDontSee('15 Dec 2026');

        // 2. Filter start_date & end_date (05 Des s/d 15 Des -> hanya 10 Des yang muncul)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-05',
                'end_date' => '2026-12-15',
            ]))
            ->assertOk()
            ->assertSee('10 Dec 2026')
            ->assertDontSee('01 Dec 2026')
            ->assertDontSee('20 Dec 2026');

        // 3. Validasi gagal jika end_date < start_date
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');
    }
}
