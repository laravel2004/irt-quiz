<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\ClassroomScheduleDayMentor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomScheduleDayMentorTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $primaryMentor;
    protected User $secondMentor;
    protected User $thirdMentor;
    protected User $outsideMentor;
    protected Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->primaryMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Utama']);
        $this->secondMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->thirdMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Ketiga']);
        $this->outsideMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Luar']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Intensif Per-Hari',
            'description' => 'Jadwal berbeda mentor per hari',
            'is_active' => true,
        ]);

        $this->classroom->mentors()->attach([
            $this->primaryMentor->id => ['is_priority' => true],
            $this->secondMentor->id => ['is_priority' => false],
            $this->thirdMentor->id => ['is_priority' => false],
        ]);
    }

    public function test_schedule_page_renders_vertical_days_and_hides_dropdown_for_unchecked_days(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_wednesday' => true,
            'is_sunday' => false,
            'is_tuesday' => false,
        ]);

        ClassroomScheduleDayMentor::create([
            'schedule_id' => $schedule->id,
            'day_of_week' => 1, // Senin
            'mentor_id' => $this->secondMentor->id,
        ]);

        ClassroomScheduleDayMentor::create([
            'schedule_id' => $schedule->id,
            'day_of_week' => 3, // Rabu
            'mentor_id' => $this->thirdMentor->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $response->assertOk()
            ->assertSee('class="schedule-days-list"', false)
            ->assertDontSee('id="mentorIdSelect"', false)
            ->assertSeeInOrder(['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']);

        $html = $response->getContent();

        // Minggu (day 0, tidak dicentang) -> wrapper tersembunyi & select disabled
        $this->assertMatchesRegularExpression('/id="day-mentor-wrap-0"[^>]*style="display:\s*none;"/', $html);
        $this->assertMatchesRegularExpression('/id="day-mentor-select-0"[^>]*disabled/', $html);

        // Senin (day 1, dicentang) -> wrapper tampil (flex) & select aktif
        $this->assertMatchesRegularExpression('/id="day-mentor-wrap-1"[^>]*style="display:\s*flex;"/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="day-mentor-select-1"[^>]*disabled/', $html);

        // Rabu (day 3, dicentang) -> wrapper tampil (flex) & select aktif
        $this->assertMatchesRegularExpression('/id="day-mentor-wrap-3"[^>]*style="display:\s*flex;"/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="day-mentor-select-3"[^>]*disabled/', $html);

        // Mentor luar kelas tidak boleh tampil sebagai pilihan dropdown
        $response->assertDontSee($this->outsideMentor->name);
    }

    public function test_superadmin_can_save_update_and_clear_per_day_mentors(): void
    {
        // 1. Simpan Senin -> secondMentor, Rabu -> thirdMentor, Jumat -> kosong (ikut Mentor Utama)
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_sunday' => '0',
                'is_monday' => '1',
                'is_tuesday' => '0',
                'is_wednesday' => '1',
                'is_thursday' => '0',
                'is_friday' => '1',
                'is_saturday' => '0',
                'day_mentors' => [
                    1 => $this->secondMentor->id,
                    3 => $this->thirdMentor->id,
                    5 => '',
                ],
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $schedule = $this->classroom->schedule()->firstOrFail();

        $this->assertTrue($schedule->is_monday);
        $this->assertTrue($schedule->is_wednesday);
        $this->assertTrue($schedule->is_friday);
        $this->assertFalse($schedule->is_sunday);

        $this->assertDatabaseHas('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 1,
            'mentor_id' => $this->secondMentor->id,
        ]);
        $this->assertDatabaseHas('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 3,
            'mentor_id' => $this->thirdMentor->id,
        ]);
        // Jumat dipilih otomatis (kosong) -> tidak perlu baris override
        $this->assertDatabaseMissing('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 5,
        ]);

        // 2. Uncheck Rabu & ganti Senin ke thirdMentor -> baris Rabu harus terhapus
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => '1',
                'is_wednesday' => '0',
                'day_mentors' => [
                    1 => $this->thirdMentor->id,
                ],
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $this->assertDatabaseHas('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 1,
            'mentor_id' => $this->thirdMentor->id,
        ]);
        $this->assertDatabaseMissing('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 3,
        ]);
    }

    public function test_day_mentors_validation_rejects_outside_mentor_and_invalid_day_key(): void
    {
        // Mentor tidak terdaftar di classroom_mentor kelas ini -> ditolak
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => '1',
                'day_mentors' => [
                    1 => $this->outsideMentor->id,
                ],
            ])
            ->assertSessionHasErrors('day_mentors.1');

        // Kode hari di luar 0..6 -> ditolak
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => '1',
                'day_mentors' => [
                    9 => $this->primaryMentor->id,
                ],
            ])
            ->assertSessionHasErrors('day_mentors');
    }

    public function test_daily_attendance_generation_automatically_assigns_mentor_by_day_of_week(): void
    {
        // Simpan jadwal: Senin -> secondMentor, Rabu -> thirdMentor, Jumat -> fallback Mentor Utama
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => '1',
                'is_wednesday' => '1',
                'is_friday' => '1',
                'day_mentors' => [
                    1 => $this->secondMentor->id,
                    3 => $this->thirdMentor->id,
                    5 => '',
                ],
            ])
            ->assertRedirect();

        // 1. Senin 2026-12-14 -> absensi otomatis untuk secondMentor
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $mondayAttendance = ClassroomAttendance::whereDate('meeting_date', '2026-12-14')->firstOrFail();
        $this->assertSame($this->secondMentor->id, (int) $mondayAttendance->mentor_id);

        // Hanya secondMentor yang bisa mengakses form absensi hari Senin
        $this->actingAs($this->secondMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $mondayAttendance->id]))
            ->assertOk();
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $mondayAttendance->id]))
            ->assertForbidden();

        // 2. Selasa 2026-12-15 (tidak aktif) -> TIDAK boleh ter-generate
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-15'])
            ->assertSuccessful();
        $this->assertDatabaseCount('classroom_attendances', 1);

        // 3. Rabu 2026-12-16 -> absensi otomatis untuk thirdMentor
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-16'])
            ->assertSuccessful();

        $wednesdayAttendance = ClassroomAttendance::whereDate('meeting_date', '2026-12-16')->firstOrFail();
        $this->assertSame($this->thirdMentor->id, (int) $wednesdayAttendance->mentor_id);

        // 4. Jumat 2026-12-18 (tidak ada override) -> fallback otomatis ke primaryMentor
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-18'])
            ->assertSuccessful();

        $fridayAttendance = ClassroomAttendance::whereDate('meeting_date', '2026-12-18')->firstOrFail();
        $this->assertSame($this->primaryMentor->id, (int) $fridayAttendance->mentor_id);
    }

    public function test_manual_generate_today_uses_mentor_registered_for_today_day_of_week(): void
    {
        $today = now('Asia/Jakarta');
        $todayDayOfWeek = $today->dayOfWeek;
        $todayColumn = ClassroomSchedule::DAY_COLUMN_MAP[$todayDayOfWeek];

        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                $todayColumn => '1',
                'day_mentors' => [
                    $todayDayOfWeek => $this->secondMentor->id,
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.classrooms.schedule.generate-today', $this->classroom->id))
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id))
            ->assertSessionHas('success');

        $attendance = ClassroomAttendance::where('classroom_id', $this->classroom->id)
            ->whereDate('meeting_date', $today->toDateString())
            ->firstOrFail();

        $this->assertSame($this->secondMentor->id, (int) $attendance->mentor_id);

        // Notifikasi di dashboard admin_sesi muncul di secondMentor, bukan di primaryMentor
        $this->actingAs($this->secondMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Pemberitahuan Jadwal Absensi')
            ->assertSee($this->classroom->name);

        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertDontSee('Pemberitahuan Jadwal Absensi');
    }

    public function test_removing_mentor_from_classroom_cleans_up_per_day_schedule_mentors(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_wednesday' => true,
        ]);

        ClassroomScheduleDayMentor::create([
            'schedule_id' => $schedule->id,
            'day_of_week' => 1,
            'mentor_id' => $this->secondMentor->id,
        ]);
        ClassroomScheduleDayMentor::create([
            'schedule_id' => $schedule->id,
            'day_of_week' => 3,
            'mentor_id' => $this->thirdMentor->id,
        ]);

        // 1. Hapus secondMentor lewat endpoint removeMentor -> day_of_week 1 dibersihkan, day_of_week 3 tetap utuh
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.mentors.destroy', [$this->classroom->id, $this->secondMentor->id]))
            ->assertOk();

        $this->assertDatabaseMissing('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 1,
        ]);
        $this->assertDatabaseHas('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 3,
            'mentor_id' => $this->thirdMentor->id,
        ]);

        // 2. Hapus thirdMentor lewat ClassroomController@update -> day_of_week 3 ikut dibersihkan
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $this->classroom->id), [
                'name' => $this->classroom->name,
                'is_active' => true,
                'mentor_ids' => [$this->primaryMentor->id],
                'priority_mentor_id' => $this->primaryMentor->id,
                'student_ids' => [],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('classroom_schedule_day_mentors', [
            'schedule_id' => $schedule->id,
            'day_of_week' => 3,
        ]);
    }
}
