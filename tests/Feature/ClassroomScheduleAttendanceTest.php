<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClassroomScheduleAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $primaryMentor;
    protected User $secondMentor;
    protected User $outsideMentor;
    protected Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->primaryMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Utama']);
        $this->secondMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->outsideMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Luar']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Intensif UTBK',
            'description' => 'Persiapan intensif',
            'is_active' => true,
        ]);

        $this->classroom->mentors()->attach([
            $this->primaryMentor->id => ['is_priority' => true],
            $this->secondMentor->id => ['is_priority' => false],
        ]);
    }

    public function test_superadmin_can_configure_schedule_and_defaults_to_primary_mentor(): void
    {
        // Non-superadmin tidak boleh akses setting jadwal
        $this->actingAs($this->primaryMentor)
            ->get(route('admin.classrooms.schedule.edit', $this->classroom->id))
            ->assertForbidden();

        // Superadmin buka halaman setting jadwal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.schedule.edit', $this->classroom->id))
            ->assertOk()
            ->assertSee('Master Jadwal');

        // Simpan jadwal tanpa mengirim mentor_id -> otomatis default ke mentor utama
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => true,
                'is_wednesday' => true,
                'is_friday' => false,
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $this->assertDatabaseHas('classroom_schedules', [
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_wednesday' => true,
            'is_friday' => false,
            'is_sunday' => false,
        ]);

        // Mentor di luar classroom_mentor harus ditolak
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'mentor_id' => $this->outsideMentor->id,
                'is_monday' => true,
            ])
            ->assertSessionHasErrors('mentor_id');
    }

    public function test_daily_command_generates_only_when_day_flag_is_true_and_is_idempotent(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_tuesday' => false,
        ]);

        // 2026-12-14 adalah hari Senin (is_monday = true) -> harus ter-generate
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertDatabaseHas('classroom_attendances', [
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
        ]);

        // Jalankan ulang di tanggal yang sama -> tidak boleh duplikat
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();
        $this->assertDatabaseCount('classroom_attendances', 1);

        // 2026-12-15 adalah hari Selasa (is_tuesday = false) -> TIDAK boleh digenerate
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-15'])
            ->assertSuccessful();
        $this->assertDatabaseCount('classroom_attendances', 1);
    }

    public function test_superadmin_can_change_mentor_only_before_attendance_is_submitted(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
        ]);

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => '2026-12-14',
        ]);

        // Tolak jika mentor pengganti tidak terdaftar di classroom_mentor kelas ini
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->outsideMentor->id,
            ])
            ->assertStatus(422);

        // Non-superadmin tidak boleh mengganti mentor
        $this->actingAs($this->primaryMentor)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->secondMentor->id,
            ])
            ->assertForbidden();

        // Berhasil ganti ke secondMentor karena belum submit absensi
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->secondMentor->id,
            ])
            ->assertOk();

        $this->assertEquals($this->secondMentor->id, $attendance->fresh()->mentor_id);

        // Tandai sudah submit absensi -> tidak boleh diganti lagi!
        $attendance->update(['submitted_at' => now()]);

        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->primaryMentor->id,
            ])
            ->assertStatus(422);

        $this->assertEquals($this->secondMentor->id, $attendance->fresh()->mentor_id);
    }

    public function test_admin_sesi_receives_notification_and_can_submit_attendance_with_link_materi_only(): void
    {
        Storage::fake('public');

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_friday' => true,
        ]);

        $today = now('Asia/Jakarta')->toDateString();

        $attendance1 = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => $today,
        ]);

        // 1. Pemberitahuan muncul di dashboard admin_sesi
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Pemberitahuan Jadwal Absensi')
            ->assertSee('Kelas Intensif UTBK')
            ->assertSee('Isi Absensi');

        // 2. Mentor lain tidak bisa membuka form absensi milik primaryMentor
        $this->actingAs($this->secondMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $attendance1->id]))
            ->assertForbidden();

        // 3. Halaman form absensi hanya menampilkan input screenshoot_zoom & link_materi (tanpa file_materi & link_record_zoom)
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $attendance1->id]))
            ->assertOk()
            ->assertSee('name="screenshoot_zoom"', false)
            ->assertSee('name="link_materi"', false)
            ->assertDontSee('name="file_materi"', false)
            ->assertDontSee('id="fileMateri"', false)
            ->assertDontSee('name="link_record_zoom"', false)
            ->assertDontSee('id="linkRecordZoom"', false);

        // 4. Validasi gagal jika link_materi kosong atau bukan URL valid
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
            ])
            ->assertSessionHasErrors('link_materi');

        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'link_materi' => 'bukan-link-valid',
            ])
            ->assertSessionHasErrors('link_materi');

        // 5. Submit hanya mengirim file_materi tanpa link_materi harus DITOLAK
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'file_materi' => UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('link_materi');

        $this->assertFalse($attendance1->fresh()->isSubmitted());
        $this->assertEmpty(Storage::disk('public')->files('attendances/materi'));

        // 6. Berhasil submit dengan screenshoot_zoom & link_materi (file_materi & link_record_zoom yang diselipkan tetap diabaikan)
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'file_materi' => UploadedFile::fake()->create('ignored.pdf', 100, 'application/pdf'),
                'link_materi' => 'https://drive.google.com/file/d/example',
                'link_record_zoom' => 'https://zoom.us/rec/example',
            ])
            ->assertRedirect(route('admin-sesi.classrooms.show', $this->classroom->id));

        $attendance1->refresh();
        $this->assertTrue($attendance1->isSubmitted());
        $this->assertNotNull($attendance1->screenshoot_zoom);
        $this->assertNull($attendance1->file_materi);
        $this->assertEquals('https://drive.google.com/file/d/example', $attendance1->link_materi);
        $this->assertNull($attendance1->link_record_zoom);
        Storage::disk('public')->assertExists($attendance1->screenshoot_zoom);
        $this->assertEmpty(Storage::disk('public')->files('attendances/materi'));

        // 7. Setelah disubmit, pemberitahuan di dashboard hilang
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertDontSee('Pemberitahuan Jadwal Absensi');
    }

    public function test_admin_sesi_classroom_attendances_are_paginated_and_filterable(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
        ]);

        // Buat 8 pertemuan berbeda (default 5 per halaman -> 2 halaman)
        $baseDate = Carbon::create(2026, 12, 1);
        for ($i = 0; $i < 8; $i++) {
            ClassroomAttendance::create([
                'schedule_id' => $schedule->id,
                'classroom_id' => $this->classroom->id,
                'mentor_id' => $this->primaryMentor->id,
                'meeting_date' => $baseDate->copy()->addDays($i)->toDateString(),
                'submitted_at' => $i === 0 ? now() : null,
            ]);
        }

        // Halaman 1 (5 item terbaru: 8..4 Des -> 1 Des tidak muncul)
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.show', $this->classroom->id))
            ->assertOk()
            ->assertSee('Menampilkan 1–5 dari 8 pertemuan')
            ->assertSee('08 Dec 2026')
            ->assertDontSee('01 Dec 2026');

        // Halaman 2 (3 item sisanya: 3..1 Des -> 1 Des muncul)
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.show', ['id' => $this->classroom->id, 'attendance_page' => 2]))
            ->assertOk()
            ->assertSee('Menampilkan 6–8 dari 8 pertemuan')
            ->assertSee('01 Dec 2026');

        // Filter status submitted -> hanya 1 pertemuan (1 Des)
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.show', ['id' => $this->classroom->id, 'attendance_status' => 'submitted']))
            ->assertOk()
            ->assertSee('Menampilkan 1–1 dari 1 pertemuan')
            ->assertSee('01 Dec 2026');
    }

    public function test_superadmin_can_edit_submitted_attendance_uploads_and_links(): void
    {
        Storage::fake('public');

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
        ]);

        $oldZoomPath = UploadedFile::fake()->image('old_zoom.png')->store('attendances/zoom', 'public');

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => '2026-12-14',
            'screenshoot_zoom' => $oldZoomPath,
            'file_materi' => null,
            'link_materi' => 'https://drive.google.com/old-materi',
            'link_record_zoom' => null,
            'submitted_at' => now(),
        ]);

        // Non-superadmin tidak boleh mengakses edit absensi
        $this->actingAs($this->primaryMentor)
            ->get(route('admin.classrooms.attendances.edit', [$this->classroom->id, $attendance->id]))
            ->assertForbidden();

        // Superadmin dapat membuka halaman edit
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.edit', [$this->classroom->id, $attendance->id]))
            ->assertOk()
            ->assertSee('Edit Upload Absensi')
            ->assertSee('https://drive.google.com/old-materi');

        // 1. Melengkapi field yang belum diisi (tambah file_materi & link_record_zoom) tanpa ganti screenshot
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.attendances.update', [$this->classroom->id, $attendance->id]), [
                'file_materi' => UploadedFile::fake()->create('tambahan.pdf', 120, 'application/pdf'),
                'link_materi' => 'https://drive.google.com/old-materi',
                'link_record_zoom' => 'https://zoom.us/rec/new-record',
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $attendance->refresh();
        $this->assertEquals($oldZoomPath, $attendance->screenshoot_zoom);
        $this->assertNotNull($attendance->file_materi);
        $this->assertEquals('https://zoom.us/rec/new-record', $attendance->link_record_zoom);
        Storage::disk('public')->assertExists($oldZoomPath);
        Storage::disk('public')->assertExists($attendance->file_materi);

        $firstMateriPath = $attendance->file_materi;

        // 2. Mengganti screenshot zoom & menghapus file materi sambil tetap mempertahankan link_materi
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.attendances.update', [$this->classroom->id, $attendance->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('new_zoom.jpg'),
                'remove_file_materi' => 1,
                'link_materi' => 'https://drive.google.com/updated-materi',
                'link_record_zoom' => 'https://zoom.us/rec/updated-record',
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $attendance->refresh();
        $this->assertNotEquals($oldZoomPath, $attendance->screenshoot_zoom);
        $this->assertNull($attendance->file_materi);
        $this->assertEquals('https://drive.google.com/updated-materi', $attendance->link_materi);
        Storage::disk('public')->assertMissing($oldZoomPath);
        Storage::disk('public')->assertMissing($firstMateriPath);
        Storage::disk('public')->assertExists($attendance->screenshoot_zoom);

        // 3. Ditolak jika menghapus keduanya (file_materi kosong & link_materi kosong)
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.attendances.update', [$this->classroom->id, $attendance->id]), [
                'link_materi' => '',
            ])
            ->assertSessionHasErrors(['file_materi', 'link_materi']);
    }
}
