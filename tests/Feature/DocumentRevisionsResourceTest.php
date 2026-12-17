<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Consultation des revisions et ouverture de la version selectionnee. */
class DocumentRevisionsResourceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_all_revision_states_are_listed_and_can_be_filtered_and_searched(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $document = FunctionalDocument::factory()->create(['title' => 'Vannes atelier']);
        $document->project->update(['name' => 'Atelier', 'code' => 'PX-111']);
        $published = DocumentRevision::factory()->create(['functional_document_id' => $document->id, 'status' => 'published', 'published_at' => now()]);
        $draft = DocumentRevision::factory()->create(['functional_document_id' => $document->id, 'sequence_number' => 1]);
        $submitted = DocumentRevision::factory()->create(['status' => 'submitted', 'numbering_scheme' => 'numeric']);
        $page = Livewire::test(ListDocumentRevisions::class)->assertSuccessful()
            ->assertCanSeeTableRecords([$published, $draft, $submitted])
            ->filterTable('status', 'published')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$draft, $submitted])
            ->resetTableFilters()->filterTable('functional_document_id', $document->id)->assertCanSeeTableRecords([$published, $draft])->assertCanNotSeeTableRecords([$submitted])
            ->resetTableFilters()->searchTable('0')->assertCanSeeTableRecords([$submitted])->assertCanNotSeeTableRecords([$published, $draft])
            ->resetTableFilters()->searchTable('Vannes atelier')->assertCanSeeTableRecords([$published, $draft])->assertCanNotSeeTableRecords([$submitted]);
        $this->assertNull($page->instance()->getTable()->getFilter('numbering_scheme'));
    }

    public function test_revision_filters_use_the_published_pointer_and_captured_history(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $document = FunctionalDocument::factory()->create(['title' => 'Fonctionnel importé']);
        $document->project->update(['name' => 'Projet Excel', 'code' => 'PX-222']);
        $document->forceFill(['word_import_key' => (string) Str::uuid()])->save();
        $historical = DocumentRevision::factory()->create(['functional_document_id' => $document->id, 'status' => 'published', 'published_at' => today()->subMonth()]);
        $published = DocumentRevision::factory()->create([
            'functional_document_id' => $document->id, 'sequence_number' => 1,
            'status' => 'published', 'published_at' => today()->endOfDay(), 'published_by' => $user->id,
            'initial_reference' => [['revision_id' => $historical->id]],
        ]);
        $document->update(['current_published_revision_id' => $published->id]);
        $draft = DocumentRevision::factory()->create(['created_by' => $user->id, 'updated_at' => today()->subDays(9)]);
        $rubric = DocumentElement::factory()->create(['functional_document_id' => $draft->functional_document_id, 'kind' => 'rubric']);
        DocumentChange::factory()->create(['revision_id' => $draft->id, 'element_id' => $rubric->id, 'operation' => 'modified', 'details' => ['word_import' => 'révision.docx']]);
        DocumentCommentThread::factory()->create(['revision_id' => $draft->id]);
        DocumentCommentThread::factory()->create(['revision_id' => $published->id, 'resolved_at' => now()]);

        $page = Livewire::test(ListDocumentRevisions::class)
            ->filterTable('project_id', [$document->project_id])->assertCanSeeTableRecords([$historical, $published])->assertCanNotSeeTableRecords([$draft])
            ->resetTableFilters()->filterTable('published_version', 'historical')->assertCanSeeTableRecords([$historical])->assertCanNotSeeTableRecords([$published, $draft])
            ->resetTableFilters()->set('activeTab', 'current')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft])
            ->set('activeTab', 'all')->filterTable('published_at', ['period' => 'custom', 'from' => today()->toDateString(), 'until' => today()->toDateString()])
            ->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft])
            ->resetTableFilters()->filterTable('published_by', $user->id)->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft])
            ->resetTableFilters()->filterTable('created_by', 'mine')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$historical, $published])
            ->resetTableFilters()->filterTable('activity_at', ['period' => 'week', 'date_type' => 'updated_at'])->assertCanNotSeeTableRecords([$draft])
            ->resetTableFilters()->filterTable('reference', 'based')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft])
            ->resetTableFilters()->filterTable('origin', 'word')->assertCanSeeTableRecords([$historical, $draft])->assertCanNotSeeTableRecords([$published])
            ->resetTableFilters()->filterTable('origin', 'application')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft])
            ->resetTableFilters()->filterTable('open_comments')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$historical, $published])
            ->resetTableFilters()->filterTable('changes', ['operations' => ['modified'], 'kinds' => ['rubric']])->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$historical, $published])
            ->resetTableFilters()->searchTable('Fonctionnel importé B')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$historical, $draft]);

        $page->searchTable('')->resetTableFilters()->set('tableDeferredFilters.project_id.values', [$document->project_id]);
        $options = $page->instance()->getTable()->getFiltersForm()->getComponentByStatePath('functional_document_id.value')->getOptions();
        $this->assertArrayHasKey($document->id, $options);
        $this->assertArrayNotHasKey($draft->functional_document_id, $options);
    }

    public function test_open_action_targets_the_selected_historical_revision(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $published = DocumentRevision::factory()->create(['status' => 'published']);
        DocumentRevision::factory()->create(['functional_document_id' => $published->functional_document_id, 'sequence_number' => 1]);
        $url = FunctionalDocumentResource::getUrl('compose', ['record' => $published->functional_document_id, 'revision' => $published->id]);
        Livewire::test(ListDocumentRevisions::class)->assertTableActionHasUrl('open', $url, $published);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $published->functional_document_id, 'revision' => $published->id])
            ->assertSuccessful()->assertSet('revisionId', $published->id)->assertSet('canEdit', false);
    }

    public function test_publishing_requires_a_comment_and_motivos_shows_the_saved_text(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $draft = DocumentRevision::factory()->create();
        $historical = DocumentRevision::factory()->create(['status' => 'published']);
        $comment = "Correction de la séquence.\n<Contrôles vérifiés>";
        $composer = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);

        $composer->callAction('publish', data: ['publication_comment' => '   '])
            ->assertHasFormErrors(['publication_comment' => 'required']);
        $this->assertSame('draft', $draft->fresh()->status);

        $composer->fillForm(['publication_comment' => " $comment "])->callMountedAction()->assertHasNoErrors();
        $draft->refresh();
        $this->assertSame('published', $draft->status);
        $this->assertSame($comment, $draft->publication_comment);

        Livewire::test(ListDocumentRevisions::class)
            ->assertTableActionHidden('motivos', $historical)
            ->assertTableActionVisible('motivos', $draft)
            ->assertDontSee('Correction de la séquence.')
            ->mountTableAction('motivos', $draft->getKey())
            ->assertMountedActionModalSee('Correction de la séquence.')
            ->assertMountedActionModalSeeHtml('&lt;Contrôles vérifiés&gt;');
    }

    public function test_revision_list_requires_authentication(): void
    {
        $this->get(DocumentRevisionResource::getUrl('index'))->assertRedirect('/admin/login');
    }
}
