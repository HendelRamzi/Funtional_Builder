<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\FunctionalDocuments\Application\ImportFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\ImportWordRevision;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007;
use Tests\TestCase;

class WordRevisionImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_revision_page_previews_a_word_and_creates_a_draft_only_on_confirmation(): void
    {
        [$user, $published] = $this->publishedDocument();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        $file = $this->wordFile('15 s');
        try {
            $upload = (new File('revision-B.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListDocumentRevisions::class)
                ->callAction('importRevision', data: [
                    'functional_document_id' => $published->functional_document_id, 'document' => $upload, 'mode' => 'partial',
                ])
                ->assertActionMounted('wordImportPreview')->assertHasNoErrors();
            $page->call('mountAction', 'validateWordImport')->assertActionMounted('wordImportRevisionPlan')
                ->assertMountedActionModalSee('10 s')->assertMountedActionModalSee('15 s');
            $this->assertDatabaseCount('document_revisions', 1);
            $page->callMountedAction()->assertHasNoErrors();
        } finally {
            fclose($file);
        }

        $draft = $published->document->draft()->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertSame($published->id, $draft->base_revision_id);
        $this->assertSame('15 s', $this->text($draft));
        $this->assertSame('10 s', $this->text($published));
        $this->assertCount(2, app(RevisionContent::class)->read($draft)->sections[0]['equipments']);
        $this->assertSame('revision-B.docx', $draft->changes()->whereNotNull('details->word_import')->firstOrFail()->details['word_import']);
        Livewire::test(ListDocumentRevisions::class)
            ->mountTableAction('wordImports', $draft->getKey())
            ->assertMountedActionModalSee('revision-B.docx');
    }

    public function test_existing_draft_requires_conflict_choices_and_rejects_an_outdated_preview(): void
    {
        [$user, $published] = $this->publishedDocument();
        $draft = app(RevisionWorkflow::class)->start($published->document, $user);
        $draft = $this->changeDraftText($draft, $user, '12 s');
        $service = app(ImportWordRevision::class);
        $document = $published->document()->firstOrFail();
        $snapshot = $service->snapshot($user, $document);
        $unchanged = $service->preview($user, $document, $snapshot, $this->parsed('10 s'), false);
        $this->assertSame([], $unchanged['changes']);

        $word = $this->parsed('15 s');
        $plan = $service->preview($user, $document, $snapshot, $word, false);
        $change = collect($plan['changes'])->sole();
        $this->assertTrue($change['conflict']);
        $this->assertSame('12 s', $change['before']);
        $this->assertSame('15 s', $change['after']);
        try {
            $service->apply($user, $document->id, $snapshot, $word, false, [], 'revision.docx');
            $this->fail('Le conflit doit être résolu.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('chaque conflit', $exception->getMessage());
        }

        $saved = $service->apply($user, $document->id, $snapshot, $word, false, [
            'choices' => [$change['id'] => 'word'],
        ], 'revision.docx');
        $this->assertSame($draft->id, $saved->id);
        $this->assertSame('15 s', $this->text($saved));
        $this->assertSame('Description du brouillon', app(RevisionContent::class)->read($saved)->sections[0]['equipments'][0]['description']);
        $this->assertDatabaseCount('document_revisions', 2);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('depuis le début de l’import');
        $service->apply($user, $document->id, $snapshot, $word, false, [
            'choices' => [$change['id'] => 'word'],
        ], 'revision.docx');
    }

    public function test_complete_word_requires_deletion_confirmation_and_can_keep_an_equipment_identity_after_rename(): void
    {
        [$user, $published] = $this->publishedDocument();
        $service = app(ImportWordRevision::class);
        $document = $published->document;
        $snapshot = $service->snapshot($user, $document);
        $word = $this->parsed('10 s', 'XV-200');
        $wordId = $word['sections'][0]['data']['equipments'][0]['_tracking_id'];
        $original = app(RevisionContent::class)->read($published)->sections[0]['equipments'][0];
        $decision = ['matches' => [$wordId => $original['id']]];
        $plan = $service->preview($user, $document, $snapshot, $word, true, $decision['matches']);
        $this->assertContains('deleted', array_column($plan['changes'], 'operation'));
        $incomplete = $this->wordFile('15 s', unknownRubric: true);
        try {
            $review = app(PreviewFunctionalWordImport::class)->handle(stream_get_meta_data($incomplete)['uri']);
            $protected = $service->preview($user, $document, $snapshot, $review['state'], true, deletionProtection: $review['deletionProtection']);
            $this->assertNotContains('deleted', array_column($protected['changes'], 'operation'));
            $this->assertContains('modified', array_column($protected['changes'], 'operation'));
        } finally {
            fclose($incomplete);
        }
        try {
            $service->apply($user, $document->id, $snapshot, $word, true, $decision, 'revision.docx');
            $this->fail('Les suppressions doivent être confirmées.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Confirmez les suppressions', $exception->getMessage());
        }
        $this->assertDatabaseCount('document_revisions', 1);

        $draft = $service->apply($user, $document->id, $snapshot, $word, true, $decision + ['confirm_deletions' => true], 'revision.docx');
        $equipment = collect(app(RevisionContent::class)->read($draft)->sections[0]['equipments'])->keyBy('tag');
        $this->assertSame($original['id'], $equipment['XV-200']['id']);
        $this->assertTrue($equipment['XV-102']['deleted_individually']);
    }

    private function publishedDocument(): array
    {
        $user = User::factory()->superAdmin()->create();
        $project = Project::factory()->create(['lifecycle' => 'development']);
        $rubric = app(SaveRubric::class)->handle([
            'label' => 'Funcionamiento', 'section_scope' => 'all',
            'definition' => ['groups' => [['key' => 'body', 'allowed_blocks' => ['paragraph']]]],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'VANNE', 'label' => 'Vanne', 'section_code' => 'valve',
            'rubric_selection' => [['rubric_id' => $rubric->id]],
        ]);
        $word = $this->parsed('10 s');
        $first = $word['sections'][0]['data']['equipments'][0];
        $word['sections'][0]['data']['equipments'][] = [...$first, '_tracking_id' => (string) Str::uuid(), 'tag' => 'XV-102', 'rubrics' => []];
        $document = app(ImportFunctionalDocument::class)->handle($user, $project->id, 'Atelier', (string) Str::uuid(), $word, []);
        $published = app(RevisionWorkflow::class)->publish($document->draft()->sole(), $user, publicationComment: 'Référence validée.');

        return [$user, $published];
    }

    private function changeDraftText(DocumentRevision $draft, User $user, string $text): DocumentRevision
    {
        $content = app(RevisionContent::class);
        $form = $content->formState($content->read($draft)->toArray());
        $section = array_key_first($form['sections']);
        $equipment = array_key_first($form['sections'][$section]['data']['equipments']);
        $path = "sections.$section.data.equipments.$equipment";
        $rubric = array_key_first(data_get($form, $path.'.rubrics'));
        data_set($form, $path.'.description', 'Description du brouillon');
        data_set($form, $path.".rubrics.$rubric.data.content.body.0.data.text", $text);

        return app(SaveRevision::class)->handle($draft, $user, (int) $draft->save_version, $form, []);
    }

    private function text(DocumentRevision $revision): string
    {
        return app(RevisionContent::class)->read($revision)->sections[0]['equipments'][0]['rubrics'][0]['content']['body'][0]['data']['text'];
    }

    private function parsed(string $text, string $tag = 'XV-101'): array
    {
        $file = $this->wordFile($text, $tag);
        try {
            return app(PreviewFunctionalWordImport::class)->handle(stream_get_meta_data($file)['uri'])['state'];
        } finally {
            fclose($file);
        }
    }

    private function wordFile(string $text, string $tag = 'XV-101', bool $unknownRubric = false)
    {
        $word = new PhpWord;
        foreach ([1, 2, 3] as $depth) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Válvulas', 1);
        $body->addTitle($tag.' Vanne de remplissage', 2);
        $body->addTitle('Funcionamiento', 3);
        $body->addText($text);
        if ($unknownRubric) {
            $body->addTitle('Rubrique inconnue', 3);
            $body->addText('Passage à vérifier.');
        }
        $file = tmpfile();
        (new Word2007($word))->save(stream_get_meta_data($file)['uri']);

        return $file;
    }
}
