<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchFormButtonTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor;
    protected User $student;
    protected Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Satu']);
        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Test Search',
            'description' => 'Untuk pengujian tombol search',
            'is_active' => true,
        ]);

        $this->classroom->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroom->students()->attach($this->student->id);
    }

    /**
     * Memastikan setiap <form method="GET"> yang mengandung input pencarian bernama $inputName
     * memiliki elemen <button type="submit"> di dalamnya.
     */
    private function assertSearchFormHasSubmitButton(string $html, string $inputName, string $pageLabel): void
    {
        preg_match_all('/<form\b[^>]*method="GET"[^>]*>.*?<\/form>/is', $html, $matches);

        $foundFormWithInput = false;
        foreach ($matches[0] as $formHtml) {
            if (preg_match('/name="' . preg_quote($inputName, '/') . '"/i', $formHtml)) {
                $foundFormWithInput = true;
                $this->assertMatchesRegularExpression(
                    '/<button\b[^>]*type="submit"[^>]*>.*Cari.*<\/button>/is',
                    $formHtml,
                    "Form pencarian ({$inputName}) pada halaman {$pageLabel} tidak memiliki tombol submit 'Cari'."
                );
            }
        }

        $this->assertTrue(
            $foundFormWithInput,
            "Tidak ditemukan <form method=\"GET\"> dengan input name=\"{$inputName}\" pada halaman {$pageLabel}."
        );
    }

    public function test_all_admin_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('admin.classrooms.index'), 'input' => 'search', 'label' => '/admin/classrooms'],
            ['route' => route('admin.classrooms.show', $this->classroom->id), 'input' => 'mentor_search', 'label' => '/admin/classrooms/{id} (mentor)'],
            ['route' => route('admin.classrooms.show', $this->classroom->id), 'input' => 'student_search', 'label' => '/admin/classrooms/{id} (siswa)'],
            ['route' => route('admin.participants.index'), 'input' => 'search', 'label' => '/admin/participants'],
            ['route' => route('admin.questions.index'), 'input' => 'search', 'label' => '/admin/questions'],
            ['route' => route('admin.quiz-logs.index'), 'input' => 'search', 'label' => '/admin/quiz-logs'],
            ['route' => route('admin.quizzes.index'), 'input' => 'search', 'label' => '/admin/quizzes'],
            ['route' => route('admin.quizzes.import-view'), 'input' => 'search', 'label' => '/admin/quizzes/import/bank-soal'],
            ['route' => route('admin.sessions.index'), 'input' => 'search', 'label' => '/admin/sessions'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->superAdmin)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }

    public function test_all_admin_sesi_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('admin-sesi.classrooms.index'), 'input' => 'search', 'label' => '/admin-sesi/classrooms'],
            ['route' => route('admin-sesi.classrooms.show', $this->classroom->id), 'input' => 'student_search', 'label' => '/admin-sesi/classrooms/{id}'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->mentor)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }

    public function test_all_participant_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('participant.classrooms.index'), 'input' => 'search', 'label' => '/dashboard/classrooms'],
            ['route' => route('participant.exams.index'), 'input' => 'search', 'label' => '/dashboard/exams'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->student)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }
}
