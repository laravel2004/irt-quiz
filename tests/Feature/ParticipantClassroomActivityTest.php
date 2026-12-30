<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParticipantClassroomActivityTest extends TestCase
{
    use RefreshDatabase;

    protected User $student;
    protected User $outsideStudent;
    protected User $mentor;
    protected Classroom $classroom;
    protected Classroom $otherClassroom;
    protected ClassroomSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Terdaftar']);
        $this->outsideStudent = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Luar']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pembimbing']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Intensif SNBT',
            'description' => 'Persiapan SNBT',
            'is_active' => true,
        ]);
        $this->classroom->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroom->students()->attach($this->student->id);

        $this->schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'is_monday' => true,
        ]);

        $this->otherClassroom = Classroom::create([
            'name' => 'Kelas Lain',
            'is_active' => true,
        ]);
        $this->otherClassroom->mentors()->attach($this->mentor->id, ['is_priority' => true]);
    }

    public function test_classroom_detail_shows_only_submitted_attendances_as_activities(): void
    {
        $submitted = ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'screenshoot_zoom' => 'attendances/zoom/bukti.png',
            'link_materi' => 'https://drive.google.com/materi-1',
            'link_record_zoom' => 'https://zoom.us/rec/meeting-1',
            'submitted_at' => now(),
        ]);

        // Absensi belum disubmit -> tidak boleh tampil di list activity siswa
        ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-14',
            'submitted_at' => null,
        ]);

        $this->actingAs($this->student)
            ->get(route('participant.classrooms.show', $this->classroom->id))
            ->assertOk()
            ->assertSeeInOrder(['Mentor Pembimbing', 'Aktivitas Kelas (1)'])
            ->assertSee('10 Dec 2026')
            ->assertSee(route('participant.classrooms.activities.show', [$this->classroom->id, $submitted->id]), false)
            ->assertDontSee('14 Dec 2026')
            ->assertDontSee('Daftar Siswa');
    }

    public function test_student_can_open_activity_detail_and_access_materi_and_zoom_links(): void
    {
        $activity = ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'screenshoot_zoom' => 'attendances/zoom/bukti.png',
            'file_materi' => 'attendances/materi/modul.pdf',
            'link_materi' => 'https://drive.google.com/materi-1',
            'link_record_zoom' => 'https://zoom.us/rec/meeting-1',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->student)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $activity->id]))
            ->assertOk()
            ->assertSee('Materi Pembelajaran')
            ->assertSee('Rekaman Zoom Pertemuan')
            ->assertSee('Tonton Rekaman Pertemuan')
            ->assertDontSee('Link Zoom Meeting')
            ->assertSee('attendances/materi/modul.pdf', false)
            ->assertSee('https://drive.google.com/materi-1', false)
            ->assertSee('https://zoom.us/rec/meeting-1', false)
            ->assertDontSee('attendances/zoom/bukti.png', false);

        // Jika link_record_zoom kosong -> tampil pesan fallback yang rapi
        $activityWithoutZoom = ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-11',
            'screenshoot_zoom' => 'attendances/zoom/bukti2.png',
            'link_materi' => 'https://drive.google.com/materi-2',
            'link_record_zoom' => null,
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->student)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $activityWithoutZoom->id]))
            ->assertOk()
            ->assertSee('https://drive.google.com/materi-2', false)
            ->assertSee('Rekaman Zoom belum tersedia untuk pertemuan ini.');
    }

    public function test_activity_detail_enforces_enrollment_active_status_and_idor_protection(): void
    {
        $submitted = ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'link_materi' => 'https://drive.google.com/materi-1',
            'submitted_at' => now(),
        ]);

        $unsubmitted = ClassroomAttendance::create([
            'schedule_id' => $this->schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-11',
            'submitted_at' => null,
        ]);

        $otherSchedule = ClassroomSchedule::create([
            'classroom_id' => $this->otherClassroom->id,
            'mentor_id' => $this->mentor->id,
            'is_monday' => true,
        ]);
        $otherActivity = ClassroomAttendance::create([
            'schedule_id' => $otherSchedule->id,
            'classroom_id' => $this->otherClassroom->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'link_materi' => 'https://drive.google.com/secret',
            'submitted_at' => now(),
        ]);

        // Siswa yang tidak terdaftar di kelas -> 403
        $this->actingAs($this->outsideStudent)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $submitted->id]))
            ->assertForbidden();

        // Absensi yang belum disubmit -> 404
        $this->actingAs($this->student)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $unsubmitted->id]))
            ->assertNotFound();

        // Anti-IDOR: ID aktivitas milik kelas lain diakses lewat classroom siswa -> 404
        $this->actingAs($this->student)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $otherActivity->id]))
            ->assertNotFound();

        // Classroom nonaktif -> 403
        $this->classroom->update(['is_active' => false]);
        $this->actingAs($this->student)
            ->get(route('participant.classrooms.activities.show', [$this->classroom->id, $submitted->id]))
            ->assertForbidden();
    }

    public function test_activity_list_paginates_independently_with_activity_page(): void
    {
        $baseDate = Carbon::create(2026, 12, 1);
        for ($i = 0; $i < 12; $i++) {
            ClassroomAttendance::create([
                'schedule_id' => $this->schedule->id,
                'classroom_id' => $this->classroom->id,
                'mentor_id' => $this->mentor->id,
                'meeting_date' => $baseDate->copy()->addDays($i)->toDateString(),
                'link_materi' => 'https://drive.google.com/materi-'.$i,
                'submitted_at' => now(),
            ]);
        }

        // Halaman 1 (10 terbaru: 12..03 Des urut terbaru di atas -> 01 Des tidak tampil)
        $this->actingAs($this->student)
            ->get(route('participant.classrooms.show', $this->classroom->id))
            ->assertOk()
            ->assertSee('Menampilkan 1–10 dari 12 aktivitas')
            ->assertSeeInOrder(['12 Dec 2026', '11 Dec 2026', '10 Dec 2026'])
            ->assertDontSee('01 Dec 2026');

        // Halaman 2 (sisa 2: 02 & 01 Des)
        $this->actingAs($this->student)
            ->get(route('participant.classrooms.show', ['id' => $this->classroom->id, 'activity_page' => 2]))
            ->assertOk()
            ->assertSee('Menampilkan 11–12 dari 12 aktivitas')
            ->assertSee('01 Dec 2026');
    }
}
