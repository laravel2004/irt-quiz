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

class ClassroomTotalMeetingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor1;
    protected User $student1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor1 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pertama']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_create_and_edit_classroom_with_total_meetings_and_display_in_list_and_detail(): void
    {
        // Form create menampilkan input total_meetings
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.create'))
            ->assertOk()
            ->assertSee('name="total_meetings"', false);

        // Create classroom dengan total_meetings = 12
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Intensif 12x',
                'description' => 'Paket 12 pertemuan',
                'total_meetings' => 12,
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::where('name', 'Kelas Intensif 12x')->firstOrFail();
        $this->assertSame(12, $classroom->total_meetings);

        // Tampil di daftar classroom (/admin/classrooms) & detail (/admin/classrooms/{id}) & form edit
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('PERTEMUAN')
            ->assertSee('12 Pertemuan');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('12 Pertemuan');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.edit', $classroom->id))
            ->assertOk()
            ->assertSee('name="total_meetings"', false)
            ->assertSee('value="12"', false);

        // Edit classroom menjadi total_meetings = 0 (nilai 0 harus tersimpan sebagai 0, bukan null)
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif 12x',
                'description' => 'Paket habis',
                'total_meetings' => 0,
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [],
            ])
            ->assertOk();

        $this->assertSame(0, $classroom->fresh()->total_meetings);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('0 Pertemuan');

        // Edit classroom tanpa key total_meetings (backward compatibility) -> nilai lama tidak hilang
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif Renamed',
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertSame(0, $classroom->fresh()->total_meetings);

        // Edit classroom dengan total_meetings = null -> kembali tidak dibatasi
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif Unlimited',
                'total_meetings' => null,
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertNull($classroom->fresh()->total_meetings);
    }

    public function test_total_meetings_validation_rejects_negative_and_non_integer(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Validasi Kuota',
            'total_meetings' => 5,
            'is_active' => true,
        ]);

        // Nilai negatif ditolak pada store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Negatif',
                'total_meetings' => -1,
            ])
            ->assertStatus(422);

        // Nilai non-integer ditolak pada store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas String',
                'total_meetings' => 'dua belas',
            ])
            ->assertStatus(422);

        // Nilai negatif ditolak pada update
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Validasi Kuota',
                'total_meetings' => -5,
                'is_active' => true,
            ])
            ->assertStatus(422);

        $this->assertSame(5, $classroom->fresh()->total_meetings);
    }

    public function test_generating_attendance_decrements_total_meetings_and_stops_at_zero(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Kuota 2',
            'total_meetings' => 2,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
            'is_tuesday' => true,
            'is_wednesday' => true,
        ]);

        // 1. Senin 2026-12-14 -> generate berhasil, kuota 2 -> 1
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 2. Jalankan ulang di tanggal yang sama (idempotent) -> kuota TETAP 1 (tidak double decrement)
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 3. Selasa 2026-12-15 -> generate berhasil, kuota 1 -> 0
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-15'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 2);
        $this->assertSame(0, $classroom->fresh()->total_meetings);

        // 4. Rabu 2026-12-16 -> kuota 0 (habis), TIDAK boleh generate & kuota TETAP 0 (tidak minus)
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-16'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 2);
        $this->assertSame(0, $classroom->fresh()->total_meetings);
    }

    public function test_manual_generate_today_decrements_total_meetings_and_shows_error_when_exhausted(): void
    {
        $today = now('Asia/Jakarta');
        $dayColumn = ClassroomSchedule::columnForDate($today);

        // 1. Classroom dengan kuota 1 -> generate manual berhasil, kuota menjadi 0
        $classroom = Classroom::create([
            'name' => 'Kelas Manual Kuota 1',
            'total_meetings' => 1,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            $dayColumn => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.classrooms.schedule.generate-today', $classroom->id))
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroom->id))
            ->assertSessionHas('success');

        $this->assertSame(0, $classroom->fresh()->total_meetings);
        $this->assertDatabaseCount('classroom_attendances', 1);

        // 2. Classroom dengan kuota 0 -> generate manual ditolak dengan flash error kuota habis
        $classroomZero = Classroom::create([
            'name' => 'Kelas Manual Habis',
            'total_meetings' => 0,
            'is_active' => true,
        ]);
        $classroomZero->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroomZero->id,
            'mentor_id' => $this->mentor1->id,
            $dayColumn => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.classrooms.schedule.generate-today', $classroomZero->id))
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroomZero->id))
            ->assertSessionHas('error', 'Jumlah pertemuan classroom ini sudah habis (0). Tambahkan jumlah pertemuan di Edit Classroom terlebih dahulu.');

        $this->assertSame(0, $classroomZero->fresh()->total_meetings);
        $this->assertDatabaseCount('classroom_attendances', 1);
    }

    public function test_deleting_attendance_transaction_increments_total_meetings_for_pending_and_submitted(): void
    {
        Storage::fake('public');

        $classroom = Classroom::create([
            'name' => 'Kelas Refund Kuota',
            'total_meetings' => 0,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
        ]);

        $pending = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'meeting_date' => '2026-12-14',
            'submitted_at' => null,
        ]);

        $zoomPath = UploadedFile::fake()->image('zoom.png')->store('attendances/zoom', 'public');
        $submitted = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'meeting_date' => '2026-12-15',
            'screenshoot_zoom' => $zoomPath,
            'link_materi' => 'https://drive.google.com/materi',
            'submitted_at' => Carbon::now(),
        ]);

        // 1. Hapus transaksi Belum Absen -> kuota 0 -> 1
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $pending->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 2. Hapus transaksi Sudah Absen -> kuota 1 -> 2 & file storage ikut terhapus
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $submitted->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(2, $classroom->fresh()->total_meetings);
        Storage::disk('public')->assertMissing($zoomPath);
    }

    public function test_null_total_meetings_remains_null_on_generate_and_delete(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Tanpa Batas',
            'total_meetings' => null,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
        ]);

        // Generate presensi -> tetap NULL
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertNull($classroom->fresh()->total_meetings);
        $attendance = ClassroomAttendance::where('classroom_id', $classroom->id)->firstOrFail();

        // Hapus transaksi presensi -> tetap NULL (tidak berubah jadi 1)
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $attendance->id]))
            ->assertOk();

        $this->assertNull($classroom->fresh()->total_meetings);
    }
}
