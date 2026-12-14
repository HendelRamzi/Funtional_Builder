<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
        $published = DocumentRevision::factory()->create(['functional_document_id' => $document->id, 'status' => 'published', 'published_at' => now()]);
        $draft = DocumentRevision::factory()->create(['functional_document_id' => $document->id, 'sequence_number' => 1]);
        $submitted = DocumentRevision::factory()->create(['status' => 'submitted', 'numbering_scheme' => 'numeric']);
        Livewire::test(ListDocumentRevisions::class)->assertSuccessful()
            ->assertCanSeeTableRecords([$published, $draft, $submitted])
            ->filterTable('status', 'published')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$draft, $submitted])
            ->resetTableFilters()->filterTable('functional_document_id', $document->id)->assertCanSeeTableRecords([$published, $draft])->assertCanNotSeeTableRecords([$submitted])
            ->resetTableFilters()->filterTable('numbering_scheme', 'numeric')->assertCanSeeTableRecords([$submitted])->assertCanNotSeeTableRecords([$published, $draft])
            ->resetTableFilters()->searchTable('Vannes atelier')->assertCanSeeTableRecords([$published, $draft])->assertCanNotSeeTableRecords([$submitted]);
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
