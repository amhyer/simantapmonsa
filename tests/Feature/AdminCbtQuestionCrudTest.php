<?php

namespace Tests\Feature;

use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCbtQuestionCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_crud_questions_in_cbt_bank_and_logs_activity(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $bank = CbtQuestionBank::create([
            'guru_id' => $guru->id,
            'title' => 'Bank Matematika 6',
            'subject' => 'Matematika',
        ]);

        $payload = [
            'prompt' => 'Berapa 2 + 3?',
            'options' => [
                'A' => '4',
                'B' => '5',
                'C' => '6',
                'D' => '7',
            ],
            'correct_answer' => 'B',
        ];

        $this->actingAs($admin)
            ->post(route('admin.cbt.banks.questions.store', $bank), $payload)
            ->assertRedirect(route('admin.cbt.banks.show', $bank));

        $question = CbtQuestion::where('bank_id', $bank->id)->first();
        $this->assertNotNull($question);
        $this->assertSame('Berapa 2 + 3?', $question->prompt);
        $this->assertDatabaseHas('aktivitas', [
            'judul' => 'Tambah Soal CBT (Admin)',
        ]);

        $payload['prompt'] = 'Berapa 3 + 3?';
        $payload['correct_answer'] = 'C';

        $this->actingAs($admin)
            ->put(route('admin.cbt.banks.questions.update', [$bank, $question]), $payload)
            ->assertRedirect(route('admin.cbt.banks.show', $bank));

        $this->assertSame('Berapa 3 + 3?', $question->fresh()->prompt);
        $this->assertSame('C', $question->fresh()->correct_answer);

        $this->actingAs($admin)
            ->delete(route('admin.cbt.banks.questions.destroy', [$bank, $question]))
            ->assertRedirect(route('admin.cbt.banks.show', $bank));

        $this->assertDatabaseMissing('cbt_questions', ['id' => $question->id]);
    }

    public function test_admin_cannot_update_question_belonging_to_different_bank(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $bankA = CbtQuestionBank::create(['guru_id' => $guru->id, 'title' => 'Bank A', 'subject' => 'IPA']);
        $bankB = CbtQuestionBank::create(['guru_id' => $guru->id, 'title' => 'Bank B', 'subject' => 'IPS']);

        $questionB = $bankB->questions()->create([
            'prompt' => 'Soal Bank B',
            'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.cbt.banks.questions.update', [$bankA, $questionB]), [
                'prompt' => 'Hack',
                'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
                'correct_answer' => 'A',
            ])
            ->assertNotFound();
    }
}
