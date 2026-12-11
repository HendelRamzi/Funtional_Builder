<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Models\User;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentCommentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_equipment_header_opens_a_discussion_and_another_engineer_can_reply(): void
    {
        [$page, $path, $equipment] = $this->example();
        $page->callAction(TestAction::make('comments')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->assertSee('Fermer les commentaires')
            ->assertSet('commentTarget.equipment', $equipment)
            ->assertDontSee('Auteur de l’essai')
            ->set('commentDraft.body', 'Vérifier cette vanne')->call('submitComment')->assertHasNoErrors();
        $thread = array_key_first($page->get('commentThreads'));
        $originalAuthor = auth()->user();
        $otherEngineer = User::factory()->superAdmin()->create(['name' => 'Autre ingénieur']);
        $this->actingAs($otherEngineer);
        $page->call('replyToCommentThread', $thread)
            ->set('commentDraft.body', 'Vérification effectuée')->call('submitComment')->assertHasNoErrors()
            ->assertSee('Vérification effectuée')->assertSee('Autre ingénieur');
        $messages = array_values($page->get("commentThreads.$thread.messages"));
        $this->assertCount(2, $messages);
        $this->assertSame(['id' => 'user:'.$originalAuthor->id, 'name' => $originalAuthor->name], $messages[0]['author']);
        $this->assertSame(['id' => 'user:'.$otherEngineer->id, 'name' => $otherEngineer->name], $messages[1]['author']);
        $this->assertSame(['open' => 1, 'resolved' => 0], $page->instance()->commentCounts($equipment, aggregate: true));
        $page->call('closeComments')->assertSet('commentTarget', null)->assertDontSee('Fermer les commentaires');
    }

    public function test_rubric_and_equipment_discussions_have_separate_counts_and_mixed_index_states(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->callAction(TestAction::make('comments')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric])
            ->set('commentDraft.body', 'Revoir les conditions')->call('submitComment')->assertHasNoErrors();
        $resolved = array_key_first($page->get('commentThreads'));
        $page->call('toggleCommentResolution', $resolved)->call('openEquipmentComments', $equipment)
            ->set('commentDraft.body', 'Vérifier le tag')->call('submitComment')->assertHasNoErrors()
            ->assertSee('data-comments-open="1"', false)->assertSee('data-comments-resolved="1"', false);
        $this->assertSame(['open' => 1, 'resolved' => 1], $page->instance()->commentCounts($equipment, aggregate: true));
        $this->assertSame(['open' => 0, 'resolved' => 1], $page->instance()->commentCounts($equipment, $rubric));
        $this->assertSame(['open' => 1, 'resolved' => 0], $page->instance()->commentCounts($equipment));
        $page->call('openEquipmentComments', $equipment, 'resolved');
        $this->assertSame([$resolved], array_keys($page->instance()->visibleCommentThreads()));
        $page->call('toggleCommentResolution', $resolved);
        $this->assertSame(['open' => 2, 'resolved' => 0], $page->instance()->commentCounts($equipment, aggregate: true));
    }

    public function test_authors_can_edit_delete_and_remove_empty_discussions(): void
    {
        [$page, , $equipment] = $this->example();
        $page->call('openEquipmentComments', $equipment)->set('commentDraft.body', 'Premier texte')->call('submitComment');
        $thread = array_key_first($page->get('commentThreads'));
        $message = array_key_first($page->get("commentThreads.$thread.messages"));
        $page->call('editPrototypeComment', $thread, $message)->set('commentDraft.body', 'Texte corrigé')->call('submitComment')
            ->assertHasNoErrors()->assertSee('Texte corrigé')->assertSee('modifié');
        $this->assertNotNull($page->get("commentThreads.$thread.messages.$message.edited_at"));
        $page->call('deletePrototypeComment', $thread, $message)->assertSet('commentThreads', []);
    }

    public function test_another_connected_user_cannot_delete_someone_elses_message(): void
    {
        [$page, , $equipment] = $this->example();
        $page->call('openEquipmentComments', $equipment)->set('commentDraft.body', 'Message personnel')->call('submitComment');
        $thread = array_key_first($page->get('commentThreads'));
        $message = array_key_first($page->get("commentThreads.$thread.messages"));
        $this->actingAs(User::factory()->superAdmin()->create());
        $page->call('deletePrototypeComment', $thread, $message)->assertForbidden();
    }

    public function test_submitted_author_fields_cannot_override_the_connected_user(): void
    {
        [$page, , $equipment] = $this->example();
        $author = auth()->user();
        $page->call('openEquipmentComments', $equipment)
            ->set('commentDraft.actor', 'peer')->set('commentDraft.author', ['id' => 'fake', 'name' => 'Faux auteur'])
            ->set('commentDraft.body', 'Identité de session')->call('submitComment')->assertHasNoErrors();
        $thread = array_values($page->get('commentThreads'))[0];
        $this->assertSame(['id' => 'user:'.$author->id, 'name' => $author->name], array_values($thread['messages'])[0]['author']);
        $page->assertDontSee('Faux auteur');
    }

    public function test_messages_are_validated_escaped_and_discarded_on_reload(): void
    {
        [$page, , $equipment] = $this->example();
        $page->call('openEquipmentComments', $equipment)->set('commentDraft.body', '   ')->call('submitComment')
            ->assertHasErrors(['commentDraft.body' => 'required']);
        $page->set('commentDraft.body', str_repeat('a', 3001))->call('submitComment')->assertHasErrors(['commentDraft.body' => 'max']);
        $page->set('commentDraft.body', '<script>alert(1)</script>')->call('submitComment')->assertHasNoErrors()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        Livewire::test(DocumentBuilderDemo::class)->assertSet('commentThreads', []);
        $this->assertDatabaseCount('equipments', 1);
        $this->assertDatabaseCount('rubrics', 7);
    }

    public function test_comments_on_removed_rubrics_are_excluded_from_the_index(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->callAction(TestAction::make('comments')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric])
            ->set('commentDraft.body', 'Commentaire rubrique')->call('submitComment')->assertHasNoErrors();
        $page->set('data.'.$path.'.'.$equipment.'.rubrics', []);
        $this->assertSame(['open' => 0, 'resolved' => 0], $page->instance()->commentCounts($equipment, aggregate: true));
    }

    public function test_a_thread_from_another_rubric_cannot_be_changed_through_the_current_selection(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->call('openEquipmentComments', $equipment)->set('commentDraft.body', 'Commentaire équipement')->call('submitComment');
        $thread = array_key_first($page->get('commentThreads'));
        $page->callAction(TestAction::make('comments')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric])
            ->call('toggleCommentResolution', $thread)->assertNotFound();
    }

    public function test_a_resolved_thread_must_be_reopened_before_replying(): void
    {
        [$page, , $equipment] = $this->example();
        $page->call('openEquipmentComments', $equipment)->set('commentDraft.body', 'À vérifier')->call('submitComment');
        $thread = array_key_first($page->get('commentThreads'));
        $page->call('toggleCommentResolution', $thread)->call('replyToCommentThread', $thread)->assertStatus(422);
    }

    /** Prépare la vanne proposée dans la page de démonstration. */
    private function example(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->seed(DocumentBuilderDemoSeeder::class);
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $equipment = array_key_first($page->get('data.'.$path));
        $rubric = array_key_first($page->get('data.'.$path.'.'.$equipment.'.rubrics'));

        return [$page, $path, $equipment, $rubric];
    }
}
