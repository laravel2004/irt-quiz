<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomScheduleTimeTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor1;
    protected User $mentor2;
    protected User $student1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor1 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pertama']);
        $this->mentor2 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_create_classroom_with_schedule_time_persists_and_shows_on_edit_and_schedule_pages(): void
    {
        // Halaman create menampilkan input jam mulai & jam selesai
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.create'))
            ->assertOk()
            ->assertSee('name="start_time"', false)
            ->assertSee('name="end_time"', false);

        // Simpan classroom baru dengan jadwal jam 19:00 - 20:30
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Malam UTBK',
                'description' => 'Jadwal kelas malam',
                'is_active' => true,
                'start_time' => '19:00',
                'end_time' => '20:30',
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [$this->student1->id],
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::where('name', 'Kelas Malam UTBK')->firstOrFail();
        $schedule = ClassroomSchedule::where('classroom_id', $classroom->id)->first();

        $this->assertNotNull($schedule);
        $this->assertSame($this->mentor1->id, $schedule->mentor_id);
        $this->assertSame('19:00', $schedule->formattedStartTime());
        $this->assertSame('20:30', $schedule->formattedEndTime());
        $this->assertSame('19:00 - 20:30 WIB', $schedule->formattedTimeRange());
        $this->assertFalse($schedule->is_monday);

        // Halaman /admin/classrooms/{id}/schedule menampilkan nilai jam tersebut
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.schedule.edit', $classroom->id))
            ->assertOk()
            ->assertSee('name="start_time"', false)
            ->assertSee('value="19:00"', false)
            ->assertSee('name="end_time"', false)
            ->assertSee('value="20:30"', false);

        // Halaman /admin/classrooms/{id}/edit juga menampilkan nilai jam tersebut
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.edit', $classroom->id))
            ->assertOk()
            ->assertSee('value="19:00"', false)
            ->assertSee('value="20:30"', false);

        // Halaman index & show menampilkan badge jam
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('19:00 - 20:30 WIB');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('19:00 - 20:30 WIB');
    }

    public function test_create_classroom_with_start_time_only_and_without_time(): void
    {
        // 1. Hanya start_time (tanpa end_time) -> valid
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Start Only',
                'is_active' => true,
                'start_time' => '18:30',
                'end_time' => null,
            ])
            ->assertCreated();

        $classStartOnly = Classroom::where('name', 'Kelas Start Only')->firstOrFail();
        $schedule = $classStartOnly->schedule;
        $this->assertNotNull($schedule);
        $this->assertSame('18:30', $schedule->formattedStartTime());
        $this->assertNull($schedule->formattedEndTime());
        $this->assertSame('18:30 WIB', $schedule->formattedTimeRange());

        // 2. Tanpa jam sama sekali -> tidak membuat record classroom_schedules kosong
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Tanpa Jam',
                'is_active' => true,
                'start_time' => null,
                'end_time' => null,
            ])
            ->assertCreated();

        $classNoTime = Classroom::where('name', 'Kelas Tanpa Jam')->firstOrFail();
        $this->assertNull($classNoTime->schedule);
    }

    public function test_schedule_time_can_be_edited_on_schedule_page_and_syncs_back_to_classroom_edit(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Sinkronisasi',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach([
            $this->mentor1->id => ['is_priority' => true],
            $this->mentor2->id => ['is_priority' => false],
        ]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'start_time' => '19:00',
            'end_time' => '20:30',
            'is_monday' => true,
        ]);

        // Edit jam + hari + mentor di /admin/classrooms/{id}/schedule
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $classroom->id), [
                'mentor_id' => $this->mentor2->id,
                'start_time' => '16:00',
                'end_time' => '17:45',
                'is_monday' => true,
                'is_wednesday' => true,
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroom->id));

        $schedule = $classroom->schedule()->firstOrFail();
        $this->assertSame($this->mentor2->id, $schedule->mentor_id);
        $this->assertSame('16:00', $schedule->formattedStartTime());
        $this->assertSame('17:45', $schedule->formattedEndTime());
        $this->assertTrue($schedule->is_monday);
        $this->assertTrue($schedule->is_wednesday);

        // Buka /admin/classrooms/{id}/edit -> jam harus sudah berubah ke 16:00 & 17:45
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.edit', $classroom->id))
            ->assertOk()
            ->assertSee('value="16:00"', false)
            ->assertSee('value="17:45"', false);

        // Cek juga di halaman today-schedules
        ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor2->id,
            'meeting_date' => now('Asia/Jakarta')->toDateString(),
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index'))
            ->assertOk()
            ->assertSee('16:00 - 17:45 WIB');
    }

    public function test_updating_classroom_time_preserves_existing_schedule_days_and_mentor(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Preserved',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach([
            $this->mentor1->id => ['is_priority' => true],
            $this->mentor2->id => ['is_priority' => false],
        ]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor2->id,
            'start_time' => '19:00',
            'end_time' => '20:00',
            'is_tuesday' => true,
            'is_thursday' => true,
        ]);

        // Update jam via Edit Classroom
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Preserved Updated',
                'description' => 'Updated desc',
                'is_active' => true,
                'start_time' => '20:00',
                'end_time' => '21:30',
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [],
            ])
            ->assertOk();

        $schedule = $classroom->schedule()->firstOrFail();
        $this->assertSame('20:00', $schedule->formattedStartTime());
        $this->assertSame('21:30', $schedule->formattedEndTime());
        // Hari aktif & mentor jadwal TIDAK boleh tertimpa
        $this->assertSame($this->mentor2->id, $schedule->mentor_id);
        $this->assertTrue($schedule->is_tuesday);
        $this->assertTrue($schedule->is_thursday);
        $this->assertFalse($schedule->is_monday);

        // Mengosongkan jam di Edit Classroom hanya mengosongkan start_time & end_time, hari aktif tetap utuh
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Preserved Updated',
                'is_active' => true,
                'start_time' => null,
                'end_time' => null,
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [],
            ])
            ->assertOk();

        $schedule->refresh();
        $this->assertNull($schedule->formattedStartTime());
        $this->assertNull($schedule->formattedEndTime());
        $this->assertTrue($schedule->is_tuesday);
        $this->assertTrue($schedule->is_thursday);
    }

    public function test_schedule_time_validation_rules_and_seconds_normalization(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Validasi',
            'is_active' => true,
        ]);

        // 1. end_time tanpa start_time -> ditolak di Classroom store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Invalid 1',
                'end_time' => '20:00',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 2. end_time <= start_time -> ditolak di Classroom store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Invalid 2',
                'start_time' => '20:00',
                'end_time' => '19:00',
            ])
            ->assertStatus(422);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Invalid 3',
                'start_time' => '20:00',
                'end_time' => '20:00',
            ])
            ->assertStatus(422);

        // 3. Format jam tidak valid -> ditolak di Classroom update
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Validasi',
                'is_active' => true,
                'start_time' => '25:99',
            ])
            ->assertStatus(422);

        // 4. Validasi gagal di /admin/classrooms/{id}/schedule
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $classroom->id), [
                'start_time' => '',
                'end_time' => '20:00',
            ])
            ->assertSessionHasErrors('start_time');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $classroom->id), [
                'start_time' => '21:00',
                'end_time' => '20:00',
            ])
            ->assertSessionHasErrors('end_time');

        // 5. Format HH:MM:SS diterima dan dinormalisasi menjadi HH:MM
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $classroom->id), [
                'start_time' => '19:00:00',
                'end_time' => '20:30:00',
                'is_friday' => true,
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroom->id));

        $schedule = $classroom->schedule()->firstOrFail();
        $this->assertSame('19:00', $schedule->formattedStartTime());
        $this->assertSame('20:30', $schedule->formattedEndTime());
    }

    public function test_non_superadmin_cannot_update_classroom_or_schedule_time(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Proteksi',
            'is_active' => true,
        ]);

        foreach ([$this->mentor1, $this->student1] as $user) {
            $this->actingAs($user)
                ->postJson(route('admin.classrooms.store'), [
                    'name' => 'Bypass',
                    'start_time' => '19:00',
                    'end_time' => '20:00',
                ])
                ->assertForbidden();

            $this->actingAs($user)
                ->put(route('admin.classrooms.schedule.update', $classroom->id), [
                    'start_time' => '19:00',
                    'end_time' => '20:00',
                ])
                ->assertForbidden();
        }
    }

    public function test_generated_attendance_inherits_classroom_time_and_can_be_edited_per_transaction_in_today_schedules(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Transaksi Jam',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach([
            $this->mentor1->id => ['is_priority' => true],
            $this->mentor2->id => ['is_priority' => false],
        ]);

        $today = now('Asia/Jakarta');
        $dayColumn = ClassroomSchedule::columnForDate($today);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'start_time' => '19:00',
            'end_time' => '20:30',
            $dayColumn => true,
        ]);

        // 1. Generate absensi hari ini -> transaksi otomatis mewarisi jam dari classroom_schedules
        $this->artisan('classroom:generate-daily-attendances', ['--date' => $today->toDateString()])
            ->assertSuccessful();

        $attendance = ClassroomAttendance::where('classroom_id', $classroom->id)->firstOrFail();
        $this->assertSame('19:00', $attendance->formattedStartTime());
        $this->assertSame('20:30', $attendance->formattedEndTime());
        $this->assertSame('19:00 - 20:30 WIB', $attendance->effectiveTimeRange());

        // 2. Halaman today-schedules menampilkan jam & input edit jam pada modal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index'))
            ->assertOk()
            ->assertSee('19:00 - 20:30 WIB')
            ->assertSee('id="editStartTime"', false)
            ->assertSee('id="editEndTime"', false);

        // 3. Edit jam pada transaksi melalui endpoint pending attendance
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$classroom->id, $attendance->id]), [
                'mentor_id' => $this->mentor2->id,
                'meeting_date' => $today->toDateString(),
                'start_time' => '20:00',
                'end_time' => '21:30',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $attendance->refresh();
        $schedule->refresh();

        // Jam transaksi berubah menjadi 20:00 - 21:30
        $this->assertSame('20:00', $attendance->formattedStartTime());
        $this->assertSame('21:30', $attendance->formattedEndTime());
        $this->assertSame('20:00 - 21:30 WIB', $attendance->effectiveTimeRange());

        // Master jadwal classroom TIDAK berubah (tetap 19:00 - 20:30)
        $this->assertSame('19:00', $schedule->formattedStartTime());
        $this->assertSame('20:30', $schedule->formattedEndTime());

        // Halaman today-schedules & schedule riwayat menampilkan jam transaksi terbaru (20:00 - 21:30 WIB)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index'))
            ->assertOk()
            ->assertSee('20:00 - 21:30 WIB');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.schedule.edit', $classroom->id))
            ->assertOk()
            ->assertSee('value="19:00"', false)
            ->assertSee('value="20:30"', false)
            ->assertSee('20:00 - 21:30 WIB');
    }

    public function test_pending_attendance_time_validation_and_seconds_normalization(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Validasi Transaksi',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'start_time' => '19:00',
            'end_time' => '20:30',
            'is_monday' => true,
        ]);

        $todayDate = now('Asia/Jakarta')->toDateString();

        // Transaksi lama tanpa start_time/end_time tetap fallback ke jam master jadwal classroom
        $attendance = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'meeting_date' => $todayDate,
        ]);

        $this->assertSame('19:00', $attendance->effectiveStartTime());
        $this->assertSame('20:30', $attendance->effectiveEndTime());

        // 1. end_time tanpa start_time -> ditolak (422)
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$classroom->id, $attendance->id]), [
                'mentor_id' => $this->mentor1->id,
                'meeting_date' => $todayDate,
                'start_time' => null,
                'end_time' => '21:00',
            ])
            ->assertStatus(422);

        // 2. end_time <= start_time -> ditolak (422)
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$classroom->id, $attendance->id]), [
                'mentor_id' => $this->mentor1->id,
                'meeting_date' => $todayDate,
                'start_time' => '21:00',
                'end_time' => '20:00',
            ])
            ->assertStatus(422);

        // 3. Format HH:MM:SS diterima & dinormalisasi ke HH:MM
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$classroom->id, $attendance->id]), [
                'mentor_id' => $this->mentor1->id,
                'meeting_date' => $todayDate,
                'start_time' => '18:15:00',
                'end_time' => '19:45:00',
            ])
            ->assertOk();

        $attendance->refresh();
        $this->assertSame('18:15', $attendance->formattedStartTime());
        $this->assertSame('19:45', $attendance->formattedEndTime());
    }
}
