<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminClassroomTodaySchedulesTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentorA;
    protected User $mentorB;
    protected User $outsideMentor;
    protected User $basicUser;
    protected Classroom $classroomA;
    protected Classroom $classroomB;
    protected ClassroomSchedule $scheduleA;
    protected ClassroomSchedule $scheduleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentorA = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Andi']);
        $this->mentorB = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Budi']);
        $this->outsideMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Luar']);
        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Citra']);

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika Intensif', 'is_active' => true]);
        $this->classroomB = Classroom::create(['name' => 'Kelas Fisika Dasar', 'is_active' => true]);

        $this->classroomA->mentors()->attach([
            $this->mentorA->id => ['is_priority' => true],
            $this->mentorB->id => ['is_priority' => false],
        ]);
        $this->classroomB->mentors()->attach([
            $this->mentorB->id => ['is_priority' => true],
        ]);

        $this->scheduleA = ClassroomSchedule::create([
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'is_monday' => true,
        ]);
        $this->scheduleB = ClassroomSchedule::create([
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'is_monday' => true,
        ]);
    }

    public function test_classrooms_index_shows_lihat_jadwal_button(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Lihat Jadwal')
            ->assertSee(route('admin.classrooms.today-schedules.index'), false);
    }

    public function test_only_superadmin_can_access_today_schedules_and_actions(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $today,
        ]);

        foreach ([$this->mentorA, $this->basicUser] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)
                ->get(route('admin.classrooms.today-schedules.index'))
                ->assertForbidden();

            $this->actingAs($nonSuperAdmin)
                ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                    'mentor_id' => $this->mentorB->id,
                    'meeting_date' => $today,
                ])
                ->assertForbidden();

            $this->actingAs($nonSuperAdmin)
                ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomA->id, $attendance->id]))
                ->assertForbidden();
        }
    }

    public function test_today_schedules_shows_only_today_attendances_across_all_classrooms_and_supports_filters(): void
    {
        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();
        $yesterdayDate = $today->copy()->subDay()->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();

        // Jadwal hari ini di Classroom A (Belum Absen)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'submitted_at' => null,
        ]);

        // Jadwal hari ini di Classroom B (Sudah Absen)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'meeting_date' => $todayDate,
            'link_materi' => 'https://drive.google.com/fisika-today',
            'submitted_at' => $today,
        ]);

        // Jadwal kemarin & besok di Classroom C -> TIDAK boleh tampil
        $classroomC = Classroom::create(['name' => 'Kelas Kimia Kemarin', 'is_active' => true]);
        $scheduleC = ClassroomSchedule::create([
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $scheduleC->id,
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $yesterdayDate,
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $scheduleC->id,
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $tomorrowDate,
        ]);

        // 1. Tanpa filter: tampil Classroom A & B, tidak tampil Classroom C
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index'))
            ->assertOk()
            ->assertSee('Kelas Matematika Intensif')
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Kimia Kemarin');

        // 2. Filter status = pending -> hanya Classroom A
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Kelas Matematika Intensif')
            ->assertDontSee('Kelas Fisika Dasar');

        // 3. Filter status = submitted -> hanya Classroom B
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['status' => 'submitted']))
            ->assertOk()
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Matematika Intensif');

        // 4. Filter search nama classroom
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['search' => 'fisika']))
            ->assertOk()
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Matematika Intensif');
    }

    public function test_superadmin_can_edit_pending_attendance_and_validates_mentor_and_duplicate_date(): void
    {
        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();
        $nextWeekDate = $today->copy()->addDays(7)->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
        ]);

        // Jadwal lain di tanggal besok pada schedule yang sama (untuk uji duplikasi tanggal)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $tomorrowDate,
        ]);

        // 1. Tolak mentor yang tidak terdaftar di classroom A
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->outsideMentor->id,
                'meeting_date' => $todayDate,
            ])
            ->assertStatus(422);

        // 2. Tolak tanggal duplikat pada schedule yang sama
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorB->id,
                'meeting_date' => $tomorrowDate,
            ])
            ->assertStatus(422);

        // 3. Berhasil update mentor & tanggal pertemuan yang valid
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorB->id,
                'meeting_date' => $nextWeekDate,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $attendance->refresh();
        $this->assertEquals($this->mentorB->id, $attendance->mentor_id);
        $this->assertEquals($nextWeekDate, $attendance->meeting_date->toDateString());

        // 4. Jika sudah disubmit, endpoint edit pending harus ditolak (422)
        $attendance->update(['submitted_at' => now()]);
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorA->id,
                'meeting_date' => $nextWeekDate,
            ])
            ->assertStatus(422);
    }

    public function test_superadmin_edit_submitted_attendance_from_today_schedules_redirects_back(): void
    {
        $todayDate = now('Asia/Jakarta')->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'link_materi' => 'https://drive.google.com/lama',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.edit', [$this->classroomA->id, $attendance->id, 'redirect_to' => 'today_schedules']))
            ->assertOk()
            ->assertSee('Kembali ke Jadwal Absensi Hari Ini');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.attendances.update', [$this->classroomA->id, $attendance->id]), [
                'redirect_to' => 'today_schedules',
                'link_materi' => 'https://drive.google.com/baru',
            ])
            ->assertRedirect(route('admin.classrooms.today-schedules.index'));

        $this->assertEquals('https://drive.google.com/baru', $attendance->fresh()->link_materi);
    }

    public function test_superadmin_can_delete_pending_and_submitted_attendance_with_storage_cleanup(): void
    {
        Storage::fake('public');

        $todayDate = now('Asia/Jakarta')->toDateString();

        // 1. Hapus jadwal yang Belum Absen
        $pending = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'submitted_at' => null,
        ]);

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomA->id, $pending->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('classroom_attendances', ['id' => $pending->id]);

        // 2. Hapus jadwal yang Sudah Absen beserta file upload di storage public
        $zoomPath = UploadedFile::fake()->image('zoom.png')->store('attendances/zoom', 'public');
        $materiPath = UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf')->store('attendances/materi', 'public');

        $submitted = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'meeting_date' => $todayDate,
            'screenshoot_zoom' => $zoomPath,
            'file_materi' => $materiPath,
            'link_materi' => 'https://drive.google.com/materi',
            'submitted_at' => now(),
        ]);

        Storage::disk('public')->assertExists($zoomPath);
        Storage::disk('public')->assertExists($materiPath);

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomB->id, $submitted->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('classroom_attendances', ['id' => $submitted->id]);
        Storage::disk('public')->assertMissing($zoomPath);
        Storage::disk('public')->assertMissing($materiPath);
    }
}
