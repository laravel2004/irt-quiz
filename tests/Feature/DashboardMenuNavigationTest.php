<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Classroom;
use App\Models\ExamSession;
use App\Models\ExamSessionCategory;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardMenuNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected User $basicUser;
    protected User $otherBasicUser;
    protected User $adminSesiUser;
    protected User $otherAdminSesiUser;
    protected User $regularAdminUser;
    protected ExamSession $session;
    protected Classroom $activeClassroom;
    protected Classroom $inactiveClassroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Basic']);
        $this->otherBasicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Lain']);
        $this->adminSesiUser = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Utama']);
        $this->otherAdminSesiUser = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Lain']);
        $this->regularAdminUser = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);

        $category = Category::create(['name' => 'Matematika', 'slug' => 'matematika']);
        $this->session = ExamSession::create([
            'name' => 'Tryout UTBK Batch 1',
            'code' => 'UTBK001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '23:59',
            'is_active' => true,
        ]);
        ExamSessionCategory::create([
            'exam_session_id' => $this->session->id,
            'category_id' => $category->id,
            'duration' => 60,
        ]);

        ExamSessionParticipant::create([
            'exam_session_id' => $this->session->id,
            'user_id' => $this->basicUser->id,
            'name' => $this->basicUser->name,
            'whatsapp' => '08123456789',
            'access_code' => 'BASIC01',
        ]);
        ExamSessionParticipant::create([
            'exam_session_id' => $this->session->id,
            'user_id' => $this->adminSesiUser->id,
            'name' => $this->adminSesiUser->name,
            'whatsapp' => '08123456780',
            'access_code' => 'SESI01',
        ]);

        $this->activeClassroom = Classroom::create([
            'name' => 'Kelas Intensif IPA',
            'description' => 'Kelas persiapan UTBK IPA',
            'is_active' => true,
        ]);
        $this->activeClassroom->mentors()->attach($this->adminSesiUser->id, ['is_priority' => true]);
        $this->activeClassroom->students()->attach($this->basicUser->id);

        $this->inactiveClassroom = Classroom::create([
            'name' => 'Kelas Arsip Nonaktif',
            'description' => 'Sudah ditutup',
            'is_active' => false,
        ]);
        $this->inactiveClassroom->mentors()->attach($this->adminSesiUser->id, ['is_priority' => false]);
        $this->inactiveClassroom->students()->attach($this->basicUser->id);
    }

    public function test_basic_dashboard_keeps_chart_and_shows_two_menu_links(): void
    {
        $response = $this->actingAs($this->basicUser)->get(route('participant.dashboard'));

        $response->assertOk()
            ->assertSee('Grafik Nilai Sesi Ujian')
            ->assertSee('Buka Daftar Ujian')
            ->assertSee('Buka Daftar Classroom')
            ->assertSee(route('participant.exams.index'), false)
            ->assertSee(route('participant.classrooms.index'), false)
            ->assertDontSee('Detail Sesi');
    }

    public function test_basic_user_can_open_exams_and_classrooms_new_pages(): void
    {
        // Halaman baru Daftar Ujian
        $this->actingAs($this->basicUser)
            ->get(route('participant.exams.index'))
            ->assertOk()
            ->assertSee('Tryout UTBK Batch 1')
            ->assertSee('Detail Sesi');

        // Halaman baru Daftar Classroom (hanya menampilkan classroom aktif)
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.index'))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertDontSee('Kelas Arsip Nonaktif');

        // Halaman baru Detail Classroom aktif
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.show', $this->activeClassroom->id))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertSee('Mentor Utama');

        // Ditolak akses ke classroom nonaktif atau classroom yang bukan miliknya
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.show', $this->inactiveClassroom->id))
            ->assertForbidden();

        $this->actingAs($this->otherBasicUser)
            ->get(route('participant.classrooms.show', $this->activeClassroom->id))
            ->assertForbidden();
    }

    public function test_admin_sesi_redirects_to_dashboard_and_sees_two_menus(): void
    {
        // Redirect root '/' untuk admin_sesi ke admin-sesi.dashboard
        $this->actingAs($this->adminSesiUser)
            ->get('/')
            ->assertRedirect(route('admin-sesi.dashboard'));

        // Role admin biasa TETAP redirect ke admin.sessions.index
        $this->actingAs($this->regularAdminUser)
            ->get('/')
            ->assertRedirect(route('admin.sessions.index'));

        // Dashboard admin_sesi menampilkan 2 menu: Ujian & Classroom
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Buka Daftar Ujian')
            ->assertSee('Buka Daftar Classroom')
            ->assertSee(route('admin.sessions.index'), false)
            ->assertSee(route('admin-sesi.classrooms.index'), false);
    }

    public function test_admin_sesi_can_open_assigned_classrooms_and_blocks_unauthorized_access(): void
    {
        // Daftar classroom milik admin_sesi (hanya menampilkan classroom aktif, tanpa badge/filter status)
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.classrooms.index'))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertDontSee('Kelas Arsip Nonaktif')
            ->assertDontSee('Nonaktif')
            ->assertSee('Mentor Utama');

        // Detail classroom aktif yang diampu
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.classrooms.show', $this->activeClassroom->id))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertSee('Siswa Basic')
            ->assertDontSee('Nonaktif');

        // Detail classroom nonaktif -> ditolak 403
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.classrooms.show', $this->inactiveClassroom->id))
            ->assertForbidden();

        // Admin sesi lain yang tidak ditugaskan -> 403
        $this->actingAs($this->otherAdminSesiUser)
            ->get(route('admin-sesi.classrooms.show', $this->activeClassroom->id))
            ->assertForbidden();

        // Role basic dan admin biasa ditolak masuk /admin-sesi
        $this->actingAs($this->basicUser)->get(route('admin-sesi.dashboard'))->assertForbidden();
        $this->actingAs($this->regularAdminUser)->get(route('admin-sesi.dashboard'))->assertForbidden();
    }
}
