<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomMentor;
use App\Models\ClassroomStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor1;
    protected User $mentor2;
    protected User $regularAdmin;
    protected User $student1;
    protected User $student2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor1 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pertama']);
        $this->mentor2 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->regularAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
        $this->student2 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Dua']);
    }

    public function test_only_superadmin_can_access_classroom_module(): void
    {
        $this->get(route('admin.classrooms.index'))->assertRedirect(route('login'));
        $this->actingAs($this->student1)->get(route('admin.classrooms.index'))->assertForbidden();
        $this->actingAs($this->mentor1)->get(route('admin.classrooms.index'))->assertForbidden();
        $this->actingAs($this->regularAdmin)->get(route('admin.classrooms.index'))->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Daftar Classroom');
    }

    public function test_superadmin_can_create_classroom_with_mentors_priority_and_students(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Intensif UTBK',
                'description' => 'Persiapan intensif tryout IRT',
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [$this->student1->id, $this->student2->id],
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::first();
        $this->assertNotNull($classroom);
        $this->assertEquals('Kelas Intensif UTBK', $classroom->name);
        $this->assertTrue($classroom->is_active);

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => true,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student2->id,
        ]);
    }

    public function test_superadmin_can_create_and_update_classroom_without_mentors_and_students(): void
    {
        // Create tanpa mentor_ids maupun student_ids
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Kosong Awal',
                'description' => 'Belum ada mentor dan siswa',
                'is_active' => true,
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::where('name', 'Kelas Kosong Awal')->first();
        $this->assertNotNull($classroom);
        $this->assertDatabaseCount('classroom_mentor', 0);
        $this->assertDatabaseCount('classroom_student', 0);

        // Create dengan array kosong mentor_ids & student_ids
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Array Kosong',
                'mentor_ids' => [],
                'student_ids' => [],
            ])
            ->assertCreated();

        // Update classroom tetap bisa tanpa mentor & siswa
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Kosong Diperbarui',
                'description' => 'Masih tanpa mentor dan siswa',
                'is_active' => false,
                'mentor_ids' => [],
                'student_ids' => [],
            ])
            ->assertOk();

        $this->assertEquals('Kelas Kosong Diperbarui', $classroom->fresh()->name);
        $this->assertFalse($classroom->fresh()->is_active);
    }

    public function test_mentor_must_have_admin_sesi_role(): void
    {
        // Tolak user role basic sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Basic',
                'mentor_ids' => [$this->student1->id],
            ])
            ->assertStatus(422);

        // Tolak user role superadmin sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Superadmin',
                'mentor_ids' => [$this->superAdmin->id],
            ])
            ->assertStatus(422);

        // Tolak user role admin biasa sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Admin',
                'mentor_ids' => [$this->regularAdmin->id],
            ])
            ->assertStatus(422);
    }

    public function test_student_must_have_basic_role(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Student',
                'mentor_ids' => [$this->mentor1->id],
                'student_ids' => [$this->mentor2->id],
            ])
            ->assertStatus(422);
    }

    public function test_priority_mentor_must_be_in_selected_mentor_ids(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Priority',
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor2->id,
            ])
            ->assertStatus(422);
    }

    public function test_superadmin_can_update_classroom_and_toggle_status(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Lama',
            'description' => 'Deskripsi lama',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);
        $classroom->students()->attach($this->student1->id);

        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Baru',
                'description' => 'Deskripsi baru',
                'is_active' => false,
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor2->id,
                'student_ids' => [$this->student2->id],
            ])
            ->assertOk();

        $classroom->refresh();
        $this->assertEquals('Kelas Baru', $classroom->name);
        $this->assertFalse($classroom->is_active);

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => true,
        ]);
        $this->assertDatabaseMissing('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student2->id,
        ]);

        // Toggle is_active dari false -> true
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.toggle-status', $classroom->id))
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($classroom->fresh()->is_active);
    }

    public function test_set_priority_mentor_switches_primary_mentor_atomically(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Priority Switch',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach([
            $this->mentor1->id => ['is_priority' => true],
            $this->mentor2->id => ['is_priority' => false],
        ]);

        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.mentors.priority', [$classroom->id, $this->mentor2->id]))
            ->assertOk();

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => true,
        ]);
    }

    public function test_detail_page_add_and_remove_mentors_and_students(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Detail',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.mentors.store', $classroom->id), [
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.students.store', $classroom->id), [
                'student_ids' => [$this->student1->id],
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('Kelas Detail')
            ->assertSee('Mentor Pertama')
            ->assertSee('Siswa Satu');

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.mentors.destroy', [$classroom->id, $this->mentor1->id]))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.students.destroy', [$classroom->id, $this->student1->id]))
            ->assertOk();

        $this->assertDatabaseCount('classroom_mentor', 0);
        $this->assertDatabaseCount('classroom_student', 0);
    }

    public function test_deleting_classroom_cascades_pivot_records_and_eloquent_relations_work(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Cascade',
            'is_active' => true,
        ]);
        ClassroomMentor::create([
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => true,
        ]);
        ClassroomStudent::create([
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);

        // Verifikasi relasi 2 arah
        $this->assertEquals(1, $classroom->mentors()->count());
        $this->assertEquals(1, $classroom->priorityMentors()->count());
        $this->assertEquals(1, $classroom->students()->count());
        $this->assertEquals(1, $this->mentor1->mentoredClassrooms()->count());
        $this->assertEquals(1, $this->student1->enrolledClassrooms()->count());

        // Hapus classroom
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.destroy', $classroom->id))
            ->assertOk();

        $this->assertDatabaseCount('classrooms', 0);
        $this->assertDatabaseCount('classroom_mentor', 0);
        $this->assertDatabaseCount('classroom_student', 0);
    }

    public function test_create_and_edit_pages_are_accessible_only_by_superadmin(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Halaman Terpisah',
            'description' => 'Testing new page',
            'is_active' => true,
        ]);

        // Non-superadmin ditolak
        $this->actingAs($this->mentor1)->get(route('admin.classrooms.create'))->assertForbidden();
        $this->actingAs($this->student1)->get(route('admin.classrooms.edit', $classroom->id))->assertForbidden();

        // Superadmin dapat membuka halaman create & edit
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.create'))
            ->assertOk()
            ->assertSee('Tambah Classroom Baru');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.edit', $classroom->id))
            ->assertOk()
            ->assertSee('Kelas Halaman Terpisah');
    }

    public function test_search_users_endpoint_filters_by_role_keyword_and_exclude_classroom(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Filter',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);
        $classroom->students()->attach($this->student1->id);

        // Search mentor berdasarkan nama
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', [
                'role' => 'admin_sesi',
                'search' => 'Pertama',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $this->mentor1->id);

        // Search mentor dengan exclude_classroom_id -> mentor1 tidak boleh muncul
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', [
                'role' => 'admin_sesi',
                'exclude_classroom_id' => $classroom->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $this->mentor2->id);

        // Search siswa dengan exclude_classroom_id -> student1 tidak boleh muncul
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', [
                'role' => 'basic',
                'exclude_classroom_id' => $classroom->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $this->student2->id);

        // Tolak role selain admin_sesi / basic
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', ['role' => 'superadmin']))
            ->assertStatus(422);
    }

    public function test_search_users_and_detail_page_paginate_large_student_lists(): void
    {
        // Buat 30 siswa tambahan (total 32 siswa basic)
        $bulkStudents = [];
        for ($i = 1; $i <= 30; $i++) {
            $bulkStudents[] = User::factory()->create([
                'role' => 'basic',
                'name' => sprintf('Peserta %02d', $i),
            ]);
        }

        // Uji pagination endpoint searchUsers (per_page = 25)
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', [
                'role' => 'basic',
                'page' => 1,
                'per_page' => 25,
            ]))
            ->assertOk()
            ->assertJsonCount(25, 'data.users')
            ->assertJsonPath('data.total', 32)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.last_page', 2)
            ->assertJsonPath('data.has_more', true);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.users.search', [
                'role' => 'basic',
                'page' => 2,
                'per_page' => 25,
            ]))
            ->assertOk()
            ->assertJsonCount(7, 'data.users')
            ->assertJsonPath('data.has_more', false);

        // Uji pagination & pencarian tabel siswa terdaftar pada halaman detail classroom (15 per halaman)
        $classroom = Classroom::create([
            'name' => 'Kelas Besar 600+',
            'is_active' => true,
        ]);
        $classroom->students()->attach(collect($bulkStudents)->pluck('id')->all());

        // Halaman 1 hanya menampilkan Peserta 01..15 (tidak menampilkan Peserta 30)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('Peserta 01')
            ->assertDontSee('Peserta 30');

        // Halaman 2 menampilkan Peserta 30
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', ['id' => $classroom->id, 'student_page' => 2]))
            ->assertOk()
            ->assertSee('Peserta 30');

        // Pencarian langsung menemukan Peserta 30 di halaman detail
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', ['id' => $classroom->id, 'student_search' => 'Peserta 30']))
            ->assertOk()
            ->assertSee('Peserta 30')
            ->assertDontSee('Peserta 01');
    }
}
