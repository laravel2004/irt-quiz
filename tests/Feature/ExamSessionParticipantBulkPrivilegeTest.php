<?php

namespace Tests\Feature;

use App\Models\ExamSession;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ExamSessionParticipantBulkPrivilegeTest extends TestCase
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

    public function test_session_detail_page_shows_bulk_privilege_button_and_modal_only_for_writable_roles(): void
    {
        // Superadmin melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Ubah Privilege Massal')
            ->assertSee('id="bulkPrivilegeModal"', false)
            ->assertSee(route('admin.session-participants.bulk-privilege'), false);

        // Admin Sesi juga melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->adminSesi)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Ubah Privilege Massal')
            ->assertSee('id="bulkPrivilegeModal"', false);

        // Role admin (read-only) TIDAK melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->readOnlyAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertDontSee('onclick="openBulkPrivilegeModal()"', false)
            ->assertDontSee('Ubah Privilege Massal')
            ->assertDontSee('id="bulkPrivilegeModal"', false);
    }

    public function test_superadmin_and_admin_sesi_can_bulk_update_privilege_between_general_and_premium(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'PRIV01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'PRIV02',
        ]);
        $p3 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student3->id,
            'name' => $this->student3->name,
            'whatsapp' => '0833333333',
            'privilege' => 'general',
            'access_code' => 'PRIV03',
        ]);

        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value', 60);

        // 1. Superadmin ubah p1 & p2 ke premium (uji deduplikasi juga, p3 tetap general)
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$p1->id, $p2->id, $p1->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'premium');

        $this->assertEquals('premium', $p1->fresh()->privilege);
        $this->assertEquals('premium', $p2->fresh()->privilege);
        $this->assertEquals('general', $p3->fresh()->privilege);

        // Pastikan role user di tabel users TIDAK ikut berubah
        $this->assertEquals('basic', $this->student1->fresh()->role);
        $this->assertEquals('basic', $this->student2->fresh()->role);

        // Cache detail sesi harus sudah dibersihkan
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));

        // 2. Admin Sesi ubah kembali p1 & p2 dari premium ke general
        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value_2', 60);

        $this->actingAs($this->adminSesi)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'general',
                'participant_ids' => [$p1->id, $p2->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'general');

        $this->assertEquals('general', $p1->fresh()->privilege);
        $this->assertEquals('general', $p2->fresh()->privilege);
        $this->assertEquals('general', $p3->fresh()->privilege);
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));
    }

    public function test_bulk_update_privilege_is_idempotent_when_some_participants_already_have_target_privilege(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'premium',
            'access_code' => 'IDEM01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'IDEM02',
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$p1->id, $p2->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'premium');

        $this->assertEquals('premium', $p1->fresh()->privilege);
        $this->assertEquals('premium', $p2->fresh()->privilege);
    }

    public function test_authorization_blocks_guest_basic_and_read_only_admin(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'AUTH01',
        ]);

        $payload = [
            'exam_session_id' => $this->sessionA->id,
            'privilege' => 'premium',
            'participant_ids' => [$p1->id],
        ];

        // Guest -> redirect login
        $this->post(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertRedirect(route('login'));

        // Basic -> 403
        $this->actingAs($this->student1)
            ->postJson(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertForbidden();

        // Read-only admin -> 403
        $this->actingAs($this->readOnlyAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertForbidden();

        $this->assertEquals('general', $p1->fresh()->privilege);
    }

    public function test_validation_rejects_invalid_privilege_empty_ids_and_cross_session_participants(): void
    {
        $pInSessionA = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'SECA01',
        ]);

        $pInSessionB = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionB->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'SECB01',
        ]);

        // 1. Array participant_ids kosong -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [],
            ])
            ->assertStatus(422);

        // 2. Nilai privilege tidak valid (bukan general/premium) -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'vip',
                'participant_ids' => [$pInSessionA->id],
            ])
            ->assertStatus(422);

        // 3. Privilege tidak dikirim -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$pInSessionA->id],
            ])
            ->assertStatus(422);

        // 4. ID peserta milik session B dikirim ke session A (Cross-session / IDOR) -> 422 & tidak ada yang berubah
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$pInSessionA->id, $pInSessionB->id],
            ])
            ->assertStatus(422);

        $this->assertEquals('general', $pInSessionA->fresh()->privilege);
        $this->assertEquals('general', $pInSessionB->fresh()->privilege);
    }
}
