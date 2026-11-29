<?php

namespace Tests\Feature\Admin\Catalog;

use App\Filament\Resources\ProductQuestions\Pages\ManageProductQuestions;
use App\Models\ProductQuestion;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductQuestionResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_renders_and_filters_unanswered_questions(): void
    {
        $this->actingAsAdmin();

        $open = ProductQuestion::factory()->create(['content' => 'Máy có trả góp không ạ?']);
        $answered = ProductQuestion::factory()->approved()->create();
        $reply = ProductQuestion::factory()->staffReplyTo($answered)->create();

        Livewire::test(ManageProductQuestions::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$open, $answered, $reply])
            ->filterTable('kind', 'unanswered')
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$answered, $reply]);

        $this->get('/backend/product-questions')->assertOk()->assertSee('Máy có trả góp không ạ?');
    }

    public function test_staff_answer_creates_an_approved_child_row_and_approves_the_question(): void
    {
        $this->actingAs(User::factory()->create());
        $question = ProductQuestion::factory()->create();

        Livewire::test(ManageProductQuestions::class)
            ->callAction(TestAction::make('answer')->table($question), [
                'content' => 'Dạ có, Toshiko hỗ trợ trả góp 0% qua thẻ tín dụng.',
                'approve_question' => true,
            ])
            ->assertHasNoFormErrors();

        $this->assertTrue($question->refresh()->is_approved);

        $answer = $question->replies()->sole();
        $this->assertTrue($answer->is_staff);
        $this->assertTrue($answer->is_approved);
        $this->assertSame($question->product_id, $answer->product_id);
        $this->assertSame('Dạ có, Toshiko hỗ trợ trả góp 0% qua thẻ tín dụng.', $answer->content);

        // An answer opens in the edit modal with its question shown.
        Livewire::test(ManageProductQuestions::class)
            ->mountAction(TestAction::make('edit')->table($answer))
            ->assertSee($question->content)
            ->callMountedAction()
            ->assertHasNoFormErrors();
    }

    public function test_approve_reject_and_bulk_approve(): void
    {
        $this->actingAsAdmin();
        $questions = ProductQuestion::factory()->count(2)->create();

        Livewire::test(ManageProductQuestions::class)
            ->callAction(TestAction::make('approve')->table($questions[0]));
        $this->assertTrue($questions[0]->refresh()->is_approved);

        Livewire::test(ManageProductQuestions::class)
            ->callAction(TestAction::make('reject')->table($questions[0]));
        $this->assertFalse($questions[0]->refresh()->is_approved);

        Livewire::test(ManageProductQuestions::class)
            ->selectTableRecords($questions)
            ->callAction(TestAction::make('approveSelected')->table()->bulk());
        $this->assertSame(2, ProductQuestion::query()->approved()->count());
    }

    public function test_sales_role_cannot_answer(): void
    {
        $this->actingAs(User::factory()->sales()->create());
        $question = ProductQuestion::factory()->create();

        Livewire::test(ManageProductQuestions::class)
            ->assertOk()
            ->assertActionHidden(TestAction::make('answer')->table($question));
    }
}
