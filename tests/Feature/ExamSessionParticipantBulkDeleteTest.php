<?php

namespace Tests\Feature;

use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ExamSessionParticipantBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminSesi;
    protected User $readOnlyAdmin;
    protected User $student1;
    protected User $student2;
    protected User $student3;
    protected ExamSession $sessionA;
    protected ExamSession $sessionB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->adminSesi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Admin Sesi']);
        $this->readOnlyAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Read Only']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
        $this->student2 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Dua']);
        $this->student3 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Tiga']);

        $this->sessionA = ExamSession::create([
            'name' => 'Sesi Tryout A',
            'code' => 'SESIA001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);

        $this->sessionB = ExamSession::create([
            'name' => 'Sesi Tryout B',
            'code' => 'SESIB001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);
    }

    public function test_session_detail_page_shows_bulk_delete_button_and_modal_only_for_writable_roles(): void
    {
        // Superadmin melihat tombol Hapus Massal & modal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Hapus Massal')
            ->assertSee('id="bulkDeleteModal"', false)
            ->assertSee(route('admin.session-participants.bulk-destroy'), false);

        // Role admin (read-only) TIDAK melihat tombol Hapus Massal & modal
        $this->actingAs($this->readOnlyAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertDontSee('onclick="openBulkDeleteModal()"', false)
            ->assertDontSee('Hapus Massal')
            ->assertDontSee('id="bulkDeleteModal"', false);
    }

    public function test_superadmin_and_admin_sesi_can_bulk_delete_selected_participants_without_deleting_users(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'CODE01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'access_code' => 'CODE02',
        ]);
        $p3 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student3->id,
            'name' => $this->student3->name,
            'whatsapp' => '0833333333',
            'access_code' => 'CODE03',
        ]);

        // Hasil ujian milik p1 (harus ikut terhapus cascade)
        ExamResult::create([
            'exam_session_id' => $this->sessionA->id,
            'participant_id' => $p1->id,
            'total_correct' => 10,
            'total_incorrect' => 5,
            'total_blank' => 0,
            'score' => 66.7,
            'irt_score' => 550,
        ]);

        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value', 60);

        // Superadmin hapus p1 & p2 sekaligus (p3 tetap dipertahankan)
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$p1->id, $p2->id, $p1->id], // uji deduplikasi juga
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p1->id]);
        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p2->id]);
        $this->assertDatabaseHas('exam_session_participants', ['id' => $p3->id]);
        $this->assertDatabaseMissing('exam_results', ['participant_id' => $p1->id]);

        // Akun users TIDAK boleh ikut terhapus
        $this->assertDatabaseHas('users', ['id' => $this->student1->id]);
        $this->assertDatabaseHas('users', ['id' => $this->student2->id]);

        // Cache detail sesi harus sudah dibersihkan
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));

        // Admin Sesi juga dapat menghapus p3
        $this->actingAs($this->adminSesi)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$p3->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p3->id]);
    }

    public function test_authorization_blocks_guest_basic_and_read_only_admin(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'AUTH01',
        ]);

        $payload = [
            'exam_session_id' => $this->sessionA->id,
            'participant_ids' => [$p1->id],
        ];

        // Guest -> redirect login
        $this->post(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertRedirect(route('login'));

        // Basic -> 403
        $this->actingAs($this->student1)
            ->postJson(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertForbidden();

        // Read-only admin -> 403
        $this->actingAs($this->readOnlyAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertForbidden();

        $this->assertDatabaseHas('exam_session_participants', ['id' => $p1->id]);
    }

    public function test_validation_rejects_empty_ids_and_cross_session_participants(): void
    {
        $pInSessionA = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'SECA01',
        ]);

        $pInSessionB = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionB->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'access_code' => 'SECB01',
        ]);

        // 1. Array kosong -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [],
            ])
            ->assertStatus(422);

        // 2. ID peserta milik session B dikirim ke session A (Cross-session / IDOR) -> 422 & tidak ada yang terhapus
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$pInSessionA->id, $pInSessionB->id],
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('exam_session_participants', ['id' => $pInSessionA->id]);
        $this->assertDatabaseHas('exam_session_participants', ['id' => $pInSessionB->id]);
    }
}
