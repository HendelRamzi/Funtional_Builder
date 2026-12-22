<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Application\ImportFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\ImportWordRevision;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Application\WordImportRubricAliases;
use App\Modules\FunctionalDocuments\Application\WordRubricContent;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Seeders\ContentConfigurationSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007;
use Tests\TestCase;
use UnexpectedValueException;

class FunctionalWordImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_equipment_text_is_imported_before_rubrics_and_can_be_added_in_the_composer(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $project = Project::factory()->create();
        $rubric = Rubric::factory()->create(['label' => 'Control']);
        $type = app(SaveEquipment::class)->handle([
            'code' => 'PB', 'label' => 'Pulsador', 'section_code' => 'otros',
            'rubric_selection' => [['rubric_id' => $rubric->id]],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'STANDARD', 'label' => 'Standard', 'section_code' => 'otros', 'allows_equipment_text' => false,
            'rubric_selection' => [['rubric_id' => $rubric->id]],
        ]);

        $word = new PhpWord;
        for ($depth = 1; $depth <= 3; $depth++) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Otros', 1);
        $body->addTitle('Pulsador — Marcha', 2);
        $body->addText('Arranca la bomba.');
        $body->addText('Se utiliza en manual.');
        $body->addTitle('Control', 3);
        $body->addText('Verificar el nivel.');
        $body->addTitle('Pulsador — Paro', 2);
        $body->addText('Detiene la bomba.');
        $body->addTitle('Selector — Modo', 2);
        $body->addText('Tipo: PB');
        $body->addTitle('Control', 3);
        $body->addText('Mantener la posición.');
        $body->addTitle('S1 — Sélecteur standard', 2);
        $body->addText('Tipo: STANDARD');
        $body->addText('Texte hors du type.');

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $preview = app(PreviewFunctionalWordImport::class)->handle($path);
        } finally {
            fclose($file);
        }

        [$start, $stop, $selector, $standard] = $preview['state']['sections'][0]['data']['equipments'];
        $this->assertSame($type->id, $start['equipment_type_id']);
        $this->assertSame([EquipmentText::BLOCK, 'rubric_'.$rubric->id], array_column($start['rubrics'], 'type'));
        $this->assertSame("Arranca la bomba.\nSe utiliza en manual.", $start['rubrics'][0]['data']['content']['body'][0]['data']['text']);
        $this->assertSame('Detiene la bomba.', $stop['rubrics'][0]['data']['content']['body'][0]['data']['text']);
        $this->assertSame(['rubric_'.$rubric->id], array_column($selector['rubrics'], 'type'));
        $this->assertSame([], $standard['rubrics']);
        $this->assertStringContainsString('Le type d’équipement ne permet pas le texte direct.', implode(' ', $preview['warnings']));

        $document = app(ImportFunctionalDocument::class)->handle($admin, $project->id, 'Pulsadores', (string) Str::uuid(), $preview['state'], []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSee('Arranca la bomba.');
        $section = array_key_first($page->get('data.sections'));
        $equipments = $page->get("data.sections.$section.data.equipments");
        $selectorKey = collect($equipments)->search(fn (array $equipment): bool => $equipment['tag'] === 'Selector');
        $selectorId = $equipments[$selectorKey]['_tracking_id'];
        $schema = "sections.$section.data.equipments.$selectorKey.rubrics";
        $add = TestAction::make('addEquipmentText')->schemaComponent($schema, 'form');
        $page->assertSee('Ajouter un texte')
            ->mountAction($add)
            ->assertSet('mountedActions.0.name', 'addEquipmentText')
            ->assertMountedActionModalSee('Ajouter un texte d’équipement');
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $page->set("mountedActions.0.data.content.body.$block.data.text", 'Texte direct du sélecteur.')
            ->callMountedAction()->assertHasNoErrors()->call('saveDocument')->assertHasNoErrors();

        $saved = app(RevisionContent::class)->read($document->draft()->firstOrFail());
        $selector = collect($saved->sections[0]['equipments'])->firstWhere('id', $selectorId);
        $this->assertSame(EquipmentText::ID, $selector['rubrics'][0]['definition']['id']);
        $this->assertSame('Texte direct du sélecteur.', $selector['rubrics'][0]['content']['body'][0]['data']['text']);

        app(RevisionWorkflow::class)->publish($document->draft()->firstOrFail(), $admin, publicationComment: 'Version de référence');
        $import = app(ImportWordRevision::class);
        $incoming = $preview['state'];
        $incoming['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content']['body'][0]['data']['text'] = 'Arranque corregido.';
        $next = $import->apply($admin, $document->id, $import->snapshot($admin, $document->fresh()), $incoming, false, [], 'revision.docx');
        $updated = app(RevisionContent::class)->read($next);
        $start = collect($updated->sections[0]['equipments'])->firstWhere('description', 'Marcha');
        $this->assertSame('Arranque corregido.', $start['rubrics'][0]['content']['body'][0]['data']['text']);
    }

    public function test_a_word_preview_becomes_a_real_document_only_after_validation(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $this->seed(ContentConfigurationSeeder::class);
        $conditions = Rubric::where('label', 'Condiciones abrir-cerrar')->firstOrFail();
        $alarms = Rubric::where('label', 'Alarmas')->firstOrFail();
        $type = app(SaveEquipment::class)->handle([
            'code' => 'VANNE-S', 'label' => 'Vanne de sécurité', 'section_code' => 'valve',
            'rubric_selection' => [['rubric_id' => $conditions->id], ['rubric_id' => $alarms->id]],
        ]);

        $word = new PhpWord;
        for ($depth = 1; $depth <= 4; $depth++) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('1. Válvulas', 1);
        $body->addTitle('XV-101 — Vanne de remplissage', 2);
        $body->addText('Tipo: VANNE-S');
        $body->addTitle('Condiciones abrir - cerrar', 3);
        $body->addTitle('Abrir (AND)', 4);
        $body->addListItem('Séquence de remplissage active', 0);
        $body->addListItemRun(1)->addText("Capteur d'arrêt prêt");
        $body->addTitle('Cerrar (OR)', 4);
        $body->addListItem('Arrêt demandé', 0);
        $body->addTitle('Alarmas', 3);
        $alarm = $body->addListItemRun(0);
        $alarm->addText('AH – ', ['bold' => true]);
        $alarm->addText('95,5 %, activada despues de 20 s.');

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $result = app(PreviewFunctionalWordImport::class)->handle($path);
            $this->assertSame([], $result['warnings']);
            $state = $result['state'];
            $equipment = $state['sections'][0]['data']['equipments'][0];
            $this->assertSame('valve', $state['sections'][0]['type']);
            $this->assertSame($type->id, $equipment['equipment_type_id']);
            $this->assertSame('XV-101', $equipment['tag']);
            $this->assertSame('Vanne de remplissage', $equipment['description']);
            $rubrics = array_column(array_column($equipment['rubrics'], 'data'), 'content', 'rubric_id');
            $item = $rubrics[$conditions->id]['abrir'][0]['data']['items'][0];
            $this->assertSame("Capteur d'arrêt prêt", $item['children'][0]['text']);
            $alarmBlock = $rubrics[$alarms->id]['body'][0]['data'];
            $this->assertSame('%', $alarmBlock['unit']);
            $this->assertSame(95.5, $alarmBlock['alarms'][0]['value']);
            $this->assertSame(20.0, $alarmBlock['alarms'][0]['delay']);

            $upload = (new File('fonctionnel.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->assertHasNoErrors()
                ->assertActionMounted('wordImportPreview')
                ->assertMountedActionModalSee('XV-101')
                ->assertMountedActionModalSee('Texte Word')
                ->assertMountedActionModalSee('Arbre de l’import')
                ->assertMountedActionModalDontSee('JSON du formulaire')
                ->assertMountedActionModalDontSee('Éléments à vérifier');
            $this->assertDatabaseCount('functional_documents', 0);
            $this->assertDatabaseCount('document_revisions', 0);

            $project = Project::factory()->create();
            $key = $page->get('wordImportKey');
            $page->call('mountAction', 'validateWordImport')
                ->assertActionMounted('wordImportCreate')
                ->assertMountedActionModalSee('Créer le fonctionnel importé')
                ->call('mountAction', 'backToWordReview')->assertActionMounted('wordImportPreview')
                ->call('mountAction', 'validateWordImport')->assertActionMounted('wordImportCreate')
                ->assertSet('mountedActions.0.data.title', 'fonctionnel')
                ->fillForm(['project_id' => $project->id, 'title' => 'Vannes atelier'])
                ->callMountedAction()->assertHasNoErrors();

            $document = FunctionalDocument::sole();
            $page->assertRedirect(FunctionalDocumentResource::getUrl('compose', ['record' => $document]));
            $this->assertSame($project->id, $document->project_id);
            $this->assertSame('Vannes atelier', $document->title);
            $this->assertSame($admin->id, $document->created_by);
            $revision = DocumentRevision::sole();
            $this->assertSame('draft', $revision->status);
            $saved = app(RevisionContent::class)->read($revision)->sections[0]['equipments'][0];
            $this->assertSame('XV-101', $saved['tag']);
            $this->assertCount(2, $saved['rubrics']);

            $same = app(ImportFunctionalDocument::class)->handle($admin, $project->id, 'Vannes atelier', $key, $state, []);
            $this->assertTrue($same->is($document));
            $this->assertDatabaseCount('functional_documents', 1);
            $this->assertDatabaseCount('document_revisions', 1);
        } finally {
            fclose($file);
        }
    }

    public function test_ambiguous_types_are_selected_and_excluded_content_requires_confirmation(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        foreach (['VANNE-A', 'VANNE-B'] as $code) {
            app(SaveEquipment::class)->handle([
                'code' => $code, 'label' => $code, 'section_code' => 'valve', 'rubric_selection' => [],
            ]);
        }
        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true]);
        $word->addTitleStyle(2, ['bold' => true]);
        $body = $word->addSection();
        $body->addTitle('Valves', 1);
        $body->addTitle('XV-200 Vanne à identifier', 2);
        $body->addTitle('Instrumentation hors catalogue', 1);
        $body->addText('XV-999 — Équipement non classé');

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $result = app(PreviewFunctionalWordImport::class)->handle($path);
            $equipment = $result['state']['sections'][0]['data']['equipments'][0];
            $this->assertSame('XV-200', $equipment['tag']);
            $this->assertSame('Vanne à identifier', $equipment['description']);
            $this->assertNull($equipment['equipment_type_id']);
            $this->assertCount(1, $result['state']['sections'][0]['data']['equipments']);
            $this->assertContains('Valves / XV-200 — Type d’équipement à confirmer.', $result['warnings']);
            $this->assertContains('Section non reconnue « Instrumentation hors catalogue ».', $result['warnings']);
            $project = Project::factory()->create();
            $upload = (new File('selection.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListFunctionalDocuments::class)->callAction('importWord', data: ['document' => $upload]);
            $state = json_decode($page->get('wordImportJson'), true, flags: JSON_THROW_ON_ERROR);
            $equipmentId = $state['sections'][0]['data']['equipments'][0]['_tracking_id'];
            $type = Equipment::where('code', 'VANNE-B')->firstOrFail();
            $page->call('mountAction', 'validateWordImport')
                ->assertMountedActionModalSee('Type d’équipement · XV-200')
                ->fillForm(['project_id' => $project->id, 'title' => 'Vanne sélectionnée', 'types' => [$equipmentId => $type->id]])
                ->callMountedAction()->assertHasActionErrors(['accept_omissions']);
            $this->assertDatabaseCount('functional_documents', 0);

            $page->fillForm(['accept_omissions' => true])->callMountedAction()->assertHasNoErrors();
            $saved = app(RevisionContent::class)->read(DocumentRevision::sole())->sections[0]['equipments'][0];
            $this->assertSame((string) $type->id, $saved['source_key']);

        } finally {
            fclose($file);
        }
    }

    public function test_unidentified_motors_and_valves_are_saved_with_catalogue_defaults_without_selecting_types(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $project = Project::factory()->create();
        $control = Rubric::factory()->create(['label' => 'Control']);
        $special = Rubric::factory()->create(['label' => 'Información especial']);
        $motor = Equipment::factory()->forSection('motor')->create(['code' => 'Mot']);
        $motor->rubrics()->attach($control, ['position' => 0]);
        $manual = Equipment::factory()->forSection('motor')->create(['code' => 'MotMan']);
        $manual->rubrics()->attach($special, ['position' => 0]);
        Equipment::factory()->forSection('motor')->create(['code' => 'MotVar'])->rubrics()->attach($special, ['position' => 0]);
        $valve = Equipment::factory()->forSection('valve')->create(['code' => 'ValvAut', 'label' => 'Vanne automatique']);
        $manualValve = Equipment::factory()->forSection('valve')->create(['code' => 'VlvMan']);

        $word = new PhpWord;
        foreach ([1, 2, 3] as $depth) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Motores', 1);
        $body->addTitle('P3FO1MP04 Motor', 2);
        $body->addTitle('Información especial', 3);
        $body->addText('Verificar antes de arrancar.');
        $body->addTitle('P3FO1MP05 Motor manual', 2);
        $body->addText('Tipo: MotMan');
        $body->addTitle('Válvulas', 1);
        $body->addTitle('P3FO1XV01 Vanne', 2);
        $body->addText('Tipo: desconocido');
        $body->addTitle('P3FO1XV02 Vanne manuelle', 2);
        $body->addText('Tipo: VlvMan');

        $file = tmpfile();
        try {
            (new Word2007($word))->save(stream_get_meta_data($file)['uri']);
            $upload = (new File('equipements.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->assertActionMounted('wordImportPreview')->assertHasNoErrors();

            $target = array_key_first($page->get('wordImportTargets'));
            $page->assertSet("wordImportTargets.$target.options", [$control->id => 'Control'])
                ->call('selectWordImportLine', $target)
                ->fillForm(['destination' => (string) $control->id])
                ->callMountedAction()->assertHasNoErrors();

            $page->call('mountAction', 'validateWordImport')
                ->assertActionMounted('wordImportCreate')
                ->assertMountedActionModalDontSee('Type d’équipement ·')
                ->fillForm(['project_id' => $project->id])
                ->callMountedAction()->assertHasNoErrors();

            $saved = app(RevisionContent::class)->read(DocumentRevision::sole());
            $equipments = collect($saved->sections)->pluck('equipments')->collapse()->keyBy('tag');
            $this->assertSame((string) $motor->id, $equipments['P3FO1MP04']['source_key']);
            $this->assertSame((string) $manual->id, $equipments['P3FO1MP05']['source_key']);
            $this->assertSame((string) $valve->id, $equipments['P3FO1XV01']['source_key']);
            $this->assertSame((string) $manualValve->id, $equipments['P3FO1XV02']['source_key']);
            $this->assertSame('Verificar antes de arrancar.', $equipments['P3FO1MP04']['rubrics'][0]['content']['body'][0]['data']['text']);
        } finally {
            fclose($file);
        }
    }

    public function test_rubric_aliases_keep_unknown_content_out_until_resolved(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $functioning = app(SaveRubric::class)->handle([
            'label' => 'Funcionamiento', 'section_scope' => 'all',
            'definition' => ['groups' => [['key' => 'body', 'allowed_blocks' => ['paragraph']]]],
        ]);
        $interlocks = app(SaveRubric::class)->handle([
            'label' => 'Enclavamientos', 'section_scope' => 'all',
            'definition' => ['groups' => [['key' => 'body', 'allowed_blocks' => ['nested_list']]]],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'VANNE-S', 'label' => 'Vanne de sécurité', 'section_code' => 'valve',
            'rubric_selection' => [['rubric_id' => $functioning->id], ['rubric_id' => $interlocks->id]],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'MOTEUR-S', 'label' => 'Moteur de sécurité', 'section_code' => 'motor',
            'rubric_selection' => [['rubric_id' => $interlocks->id]],
        ]);

        $word = new PhpWord;
        foreach ([1, 2, 3] as $depth) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Valves', 1);
        $body->addTitle('XV-101 Vanne de remplissage', 2);
        $body->addTitle('Funcionamiento', 3);
        $body->addText('XV-200 — Ouvrir si le niveau est bas');
        $body->addTitle('', 3);
        $body->addText('Contenu sous un titre vide');
        $body->addTitle('Enclavamiento (AND)', 3);
        $body->addListItem('Pression amont disponible', 0);
        $body->addTitle('Enclavamientos', 3);
        $body->addTitle('XV-102 Vanne secondaire', 2);
        $body->addTitle('ENCLAVAMIENTO (and)', 3);
        $body->addListItem('Autre condition', 0);
        $body->addTitle('XV-103 Vanne de secours', 2);
        $body->addTitle('Enclavamiento (OR)', 3);
        $body->addListItem('Condition différente', 0);
        $body->addTitle('XV-104 Vanne déjà renseignée', 2);
        $body->addTitle('Enclavamientos', 3);
        $body->addListItem('Condition déjà reconnue', 0);
        $body->addTitle('Enclavamiento (AND)', 3);
        $body->addListItem('Doublon de rubrique', 0);
        $body->addTitle('Motores', 1);
        $body->addTitle('M-101 Moteur de transfert', 2);
        $body->addTitle('Enclavamiento (AND)', 3);
        $body->addListItem('Condition dans une autre section', 0);

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $upload = (new File('fonctionnel.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->assertHasNoErrors()
                ->assertActionMounted('wordImportPreview')
                ->assertMountedActionModalSee('Enclavamiento (AND)')
                ->assertMountedActionModalDontSee('Éléments à vérifier');
            $this->assertStringContainsString('Rubrique inconnue ou indisponible', implode(' ', $page->get('wordImportWarnings')));
            $before = json_decode($page->get('wordImportJson'), true, flags: JSON_THROW_ON_ERROR);
            $equipments = $before['sections'][0]['data']['equipments'];
            $this->assertSame(['XV-101', 'XV-102', 'XV-103', 'XV-104'], array_column($equipments, 'tag'));
            $this->assertCount(1, $equipments[0]['rubrics']);
            $this->assertSame('XV-200 — Ouvrir si le niveau est bas', $equipments[0]['rubrics'][0]['data']['content']['body'][0]['data']['text']);
            $this->assertStringNotContainsString('Pression amont', $page->get('wordImportJson'));
            $this->assertStringNotContainsString('Contenu sous un titre vide', $page->get('wordImportJson'));

            $page->call('selectWordImportLine', 6)
                ->set('mountedActions.0.data.destination', (string) $interlocks->id)
                ->assertDispatched('word-import-reveal-destination')
                ->assertMountedActionModalSeeHtml('data-word-review-destination="equipment"')
                ->fillForm(['remember' => true])
                ->callMountedAction()->assertHasNoErrors()
                ->assertDispatched('word-import-reveal-destination')
                ->assertDispatched('word-import-review-line', line: 13)
                ->assertSet('mountedActions.0.data.source_line', '13')
                ->assertMountedActionModalSeeHtml('data-word-review-destination="rubric"')
                ->assertActionMounted('wordImportPreview')
                ->assertSet('wordImportSources.6', 'corrected')
                ->assertSet('wordImportSources.10', 'corrected')
                ->assertSet('wordImportSources.13', 'ambiguous')
                ->assertSet('wordImportSources.18', 'ambiguous')
                ->assertSet('wordImportSources.22', 'corrected');

            $after = json_decode($page->get('wordImportJson'), true, flags: JSON_THROW_ON_ERROR);
            $items = $after['sections'][0]['data']['equipments'][0]['rubrics'][1]['data']['content']['body'][0]['data']['items'];
            $this->assertSame('Pression amont disponible', $items[0]['text']);
            $this->assertSame('Autre condition', $after['sections'][0]['data']['equipments'][1]['rubrics'][0]['data']['content']['body'][0]['data']['items'][0]['text']);

            $aliases = app(WordImportRubricAliases::class);
            $parser = app(PreviewFunctionalWordImport::class);
            $lines = $parser->read($path);
            $learned = $parser->review($lines, aliases: $aliases->forTemplate($admin->id, ''));
            $other = $parser->review($lines, aliases: $aliases->forTemplate($admin->id, 'Autre modèle'));
            $this->assertCount(2, $learned['state']['sections'][0]['data']['equipments'][0]['rubrics']);
            $this->assertCount(1, $learned['state']['sections'][0]['data']['equipments'][1]['rubrics']);
            $this->assertSame('ambiguous', $learned['sources'][13]);
            $this->assertSame('ambiguous', $learned['sources'][22]);
            $this->assertSame('ambiguous', $other['sources'][6]);
            $this->assertSame([], $aliases->forTemplate(User::factory()->create()->id, ''));
            $this->assertDatabaseCount('functional_documents', 0);
        } finally {
            fclose($file);
        }
    }

    public function test_word_recognises_timer_lists_and_keeps_mixed_lists_for_review(): void
    {
        $rubric = Rubric::factory()->create(['label' => 'Alarmas', 'definition' => ['groups' => [
            ['key' => 'timers', 'label' => 'Temporizadores', 'allowed_blocks' => ['bullet_list'], 'item_format' => 'timers'],
            ['key' => 'notes', 'label' => 'Notas', 'allowed_blocks' => ['bullet_list'], 'optional' => true],
        ]]]);
        app(SaveEquipment::class)->handle([
            'code' => 'CTRL', 'label' => 'Contrôleur', 'section_code' => 'pid',
            'rubric_selection' => [['rubric_id' => $rubric->id]],
        ]);
        $word = new PhpWord;
        foreach ([1, 2, 3, 4] as $depth) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Controladores', 1);
        $body->addTitle('PID-01 Débit', 2);
        $body->addTitle('Alarmas', 3);
        $body->addListItem('T01 – 5 s – Marcha', 0);
        $body->addListItem('2,5 min – Espera', 0);
        $body->addTitle('Otras condiciones', 4);
        $body->addListItem('T02 – 3 s – Paro', 0);
        $body->addListItem('Revisar el nivel.', 0);
        $body->addTitle('Notas', 4);
        $body->addListItem('T08 – 4 s – Texte cité', 0);
        $body->addTitle('Otra expresión', 4);
        $body->addText('PV > P01');

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $parser = app(PreviewFunctionalWordImport::class);
            $lines = $parser->read($path);
            $review = $parser->review($lines);
            $groups = $review['state']['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content'];
            $items = $groups['timers'][0]['data']['items'];
            $this->assertSame(['5 s', '2,5 min'], array_column($items, 'value'));
            $this->assertSame(['Marcha', 'Espera'], array_column($items, 'description'));
            $this->assertSame(['T08 – 4 s – Texte cité'], array_column($groups['notes'][0]['data']['items'], 'text'));
            $this->assertSame([6, 11], array_keys($review['targets']));
            $this->assertSame(['timers', 'notes'], array_keys($review['targets'][6]['options']));
            $this->assertSame(['notes'], array_keys($review['targets'][11]['options']));

            $corrected = $parser->review($lines, [6 => 'notes', 11 => 'notes']);
            $this->assertSame([], $corrected['warnings']);
            $this->assertSame('corrected', $corrected['sources'][7]);
        } finally {
            fclose($file);
        }
    }

    public function test_unnamed_import_groups_display_their_localized_format_and_sequence(): void
    {
        app()->setLocale('es');
        $groups = [
            ['key' => 'group_01', 'label' => null, 'allowed_blocks' => ['bullet_list'], 'item_format' => 'timers'],
            ['key' => 'group_02', 'label' => null, 'allowed_blocks' => ['bullet_list'], 'item_format' => 'text'],
            ['key' => 'group_03', 'label' => ' ', 'allowed_blocks' => ['bullet_list'], 'item_format' => 'text'],
            ['key' => 'group_04', 'label' => 'Consigna', 'allowed_blocks' => ['nested_list'], 'item_format' => 'text', 'max_depth' => 2],
        ];
        $lines = [['index' => 4, 'text' => 'PV > P01', 'heading' => null, 'kind' => 'list', 'depth' => 0, 'list' => null]];
        $parser = app(WordRubricContent::class);

        $this->assertSame([
            'group_01' => 'Temporizadores',
            'group_02' => 'Lista libre (1)',
            'group_03' => 'Lista libre (2)',
            'group_04' => 'Consigna · Lista anidada',
        ], $parser->review($groups, $lines, [])['targets'][4]['options']);
        $this->assertSame('PV > P01', $parser->review($groups, $lines, [4 => 'group_03'])['content']['group_03'][0]['data']['items'][0]['text']);
    }

    public function test_a_standard_alarm_written_as_a_word_paragraph_is_matched_to_a_structured_alarm_group(): void
    {
        $result = app(WordRubricContent::class)->review([
            ['key' => 'alarms', 'label' => null, 'allowed_blocks' => ['bullet_list'], 'item_format' => 'alarms'],
            ['key' => 'custom', 'label' => 'Notas', 'allowed_blocks' => ['bullet_list'], 'item_format' => 'text', 'optional' => true],
        ], [
            ['index' => 202, 'text' => 'WH – 6 bar', 'heading' => null, 'kind' => 'paragraph', 'depth' => null, 'list' => null],
        ], []);

        $alarm = $result['content']['alarms'][0]['data'];
        $this->assertSame('WH', $alarm['alarms'][0]['code']);
        $this->assertSame(6.0, $alarm['alarms'][0]['value']);
        $this->assertSame('bar', $alarm['unit']);
        $this->assertSame([202 => 'content'], $result['sources']);
        $this->assertSame([], $result['targets']);
    }

    public function test_word_blocks_match_named_groups_and_ambiguous_types_require_a_destination(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $setpoint = app(SaveRubric::class)->handle([
            'label' => 'Setpoint', 'section_scope' => 'all',
            'definition' => ['groups' => [
                ['key' => 'mode', 'label' => 'Selección de modo', 'allowed_blocks' => ['paragraph']],
                ['key' => 'calculation', 'label' => 'Cálculo', 'allowed_blocks' => ['paragraph'], 'optional' => true],
                ['key' => 'external', 'label' => 'Externo', 'allowed_blocks' => ['nested_list'], 'optional' => true],
                ['key' => 'start', 'label' => 'Condiciones de inicio', 'allowed_blocks' => ['nested_list']],
                ['key' => 'stop', 'label' => 'Condiciones de paro', 'allowed_blocks' => ['nested_list']],
            ]],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'CTRL', 'label' => 'Contrôleur', 'section_code' => 'pid',
            'rubric_selection' => [['rubric_id' => $setpoint->id]],
        ]);

        $word = new PhpWord;
        foreach ([1, 2, 3, 4] as $depth) {
            $word->addTitleStyle($depth, ['bold' => true]);
        }
        $body = $word->addSection();
        $body->addTitle('Controladores', 1);
        $body->addTitle('PID-01 Commande du débit', 2);
        $body->addTitle('Setpoint', 3);
        $body->addTitle('Selección modo', 4);
        $body->addText('Modo automático.');
        $body->addTitle('Condiciones de inicio', 4);
        $body->addListItem('Orden de marcha', 0);
        $body->addListItemRun(1)->addText('Confirmación de seguridad');
        $body->addTitle('Liste à vérifier', 4);
        $body->addListItem('Parada de emergencia', 0);
        $body->addTitle('Seconde liste à vérifier', 4);
        $body->addListItem('Parada manual', 0);
        $body->addTitle('Liste à vérifier', 4);
        $body->addListItem('Parada por sobrepresión', 0);
        $body->addTitle('Externo', 4);
        $body->addText('Consigne externe autorisée.');

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($path));
            $xml = str_replace('w:val="Heading1"', 'w:val="Heading01"', $archive->getFromName('word/document.xml'));
            $toc = <<<'XML'
                <w:sdt><w:sdtPr><w:docPartObj><w:docPartGallery w:val="Table of Contents"/></w:docPartObj></w:sdtPr>
                <w:sdtContent><w:p><w:r><w:t>Contenido</w:t></w:r></w:p>
                <w:p><w:r><w:t>Équipement dans le sommaire</w:t></w:r></w:p></w:sdtContent></w:sdt>
                <w:p><w:pPr><w:pStyle w:val="TOC1"/></w:pPr><w:r><w:t>Entrée de sommaire hors du contrôle</w:t></w:r></w:p>
                <w:p><w:fldSimple w:instr=" INDEX "><w:r><w:t>Index généré</w:t></w:r></w:fldSimple></w:p>
                XML;
            $archive->addFromString('word/document.xml', str_replace('<w:body>', '<w:body>'.$toc, $xml));
            $archive->close();

            $parser = app(PreviewFunctionalWordImport::class);
            $lines = $parser->read($path);
            $this->assertSame('Controladores', $lines[0]['text']);
            $result = $parser->review($lines);
            $rubric = $result['state']['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content'];
            $this->assertSame('Modo automático.', $rubric['mode'][0]['data']['text']);
            $this->assertSame(4, $lines[3]['heading']);
            $this->assertArrayNotHasKey(4, $result['targets']);
            $this->assertSame('Consigne externe autorisée.', $rubric['external'][0]['data']['items'][0]['text']);
            $this->assertSame('Confirmación de seguridad', $rubric['start'][0]['data']['items'][0]['children'][0]['text']);
            $this->assertArrayNotHasKey('stop', $rubric);
            $this->assertSame('group', $result['targets'][9]['kind']);
            $this->assertSame([
                'external' => 'Externo · Liste imbriquée',
                'start' => 'Condiciones de inicio · Liste imbriquée',
                'stop' => 'Condiciones de paro · Liste imbriquée',
            ], $result['targets'][9]['options']);
            $upload = (new File('setpoint.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $page = Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->assertMountedActionModalSee('3 à vérifier')
                ->assertMountedActionModalDontSee('Équipement dans le sommaire')
                ->call('nextWordImportReviewLine')->assertDispatched('word-import-review-line', line: 9)
                ->assertSet('mountedActions.0.data.source_line', '9')
                ->call('nextWordImportReviewLine')->assertDispatched('word-import-review-line', line: 11)
                ->call('nextWordImportReviewLine')->assertDispatched('word-import-review-line', line: 13)
                ->call('nextWordImportReviewLine')->assertDispatched('word-import-review-line', line: 9)
                ->set('mountedActions.0.data.destination', 'stop')
                ->assertDispatched('word-import-reveal-destination')
                ->assertMountedActionModalSeeHtml('data-word-review-destination="rubric"')
                ->callMountedAction()->assertHasNoErrors()
                ->assertActionMounted('wordImportPreview')
                ->assertSet('wordImportSources.9', 'corrected')
                ->assertSet('wordImportSources.13', 'corrected')
                ->assertMountedActionModalSeeHtml('data-word-review-destination="group"')
                ->assertMountedActionModalSee('1 à vérifier')
                ->assertDispatched('word-import-review-line', line: 11)
                ->assertSet('mountedActions.0.data.source_line', '11')
                ->fillForm(['destination' => 'start'])
                ->callMountedAction()->assertHasNoErrors()
                ->assertMountedActionModalDontSee('1 à vérifier')
                ->call('nextWordImportReviewLine')->assertNotDispatched('word-import-review-line');
            $corrected = json_decode($page->get('wordImportJson'), true, flags: JSON_THROW_ON_ERROR);
            $stopItems = $corrected['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content']['stop'][0]['data']['items'];
            $this->assertSame(['Parada de emergencia', 'Parada por sobrepresión'], array_column($stopItems, 'text'));

            $page->call('selectWordImportLine', 9)
                ->fillForm(['destination' => 'auto'])
                ->callMountedAction()->assertHasNoErrors()
                ->assertMountedActionModalSee('1 à vérifier');
        } finally {
            fclose($file);
        }
    }

    public function test_special_tags_use_the_tag_and_description_in_otros_and_custom_sequence_sections(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $project = Project::factory()->create();
        app(SaveEquipment::class)->handle([
            'code' => 'OTROS', 'label' => 'Otros', 'section_code' => 'otros', 'rubric_selection' => [],
        ]);
        $sequences = DocumentSectionType::create(['label' => 'SECUENCIAS']);
        app(SaveEquipment::class)->handle([
            'code' => 'SECUENCIA', 'label' => 'Secuencia', 'section_code' => $sequences->code, 'rubric_selection' => [],
        ]);
        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true]);
        $word->addTitleStyle(2, ['bold' => true]);
        $body = $word->addSection();
        $body->addTitle('Otros', 1);
        $body->addTitle('Pulsador Arranque común', 2);
        $body->addTitle('PULSADOR: Paro línea', 2);
        $body->addTitle('Secuencia Arranque común', 2);
        $body->addTitle('SECUENCIA — Paro línea', 2);
        $body->addTitle('Selector habilitar P3CA1XV01', 2);
        $body->addTitle('SELECTOR:habilitar P3CA1XV02', 2);
        $body->addTitle('Secuencias', 1);
        $body->addTitle('Secuencia Krofta', 2);
        $body->addTitle('Secuencia Poseidon', 2);
        $body->addTitle('Secuencia Purgomat', 2);

        $file = tmpfile();
        try {
            $path = stream_get_meta_data($file)['uri'];
            (new Word2007($word))->save($path);
            $parser = app(PreviewFunctionalWordImport::class);
            $lines = $parser->read($path);
            $preview = $parser->review($lines);
            $this->assertSame([], $preview['warnings']);

            $otrosLines = array_slice($lines, 0, 7);
            $duplicate = [...$otrosLines, [...$lines[2], 'text' => 'pulsador  PARO   LÍNEA']];
            $this->assertContains('Tag en double « pulsador · PARO LÍNEA ».', $parser->review($duplicate)['warnings']);
            $duplicate = [...$otrosLines, [...$lines[4], 'text' => 'secuencia paro LÍNEA'], [...$lines[6], 'text' => 'selector habilitar  P3CA1XV02']];
            $warnings = $parser->review($duplicate)['warnings'];
            $this->assertContains('Tag en double « secuencia · paro LÍNEA ».', $warnings);
            $this->assertContains('Tag en double « selector · habilitar P3CA1XV02 ».', $warnings);
            $duplicate = [...$lines, [...$lines[8], 'text' => 'SECUENCIA: KROFTA']];
            $this->assertContains('Tag en double « SECUENCIA · KROFTA ».', $parser->review($duplicate)['warnings']);
            $ordinary = [$lines[0], [...$lines[1], 'text' => 'XV-100 A'], [...$lines[2], 'text' => 'XV-100 B']];
            $this->assertContains('Tag en double « XV-100 ».', $parser->review($ordinary)['warnings']);
            $outside = [[...$lines[0], 'text' => 'Válvulas'], $lines[5], [...$lines[6], 'text' => 'Selector habilitar P3CA1XV02']];
            $this->assertContains('Tag en double « Selector ».', $parser->review($outside)['warnings']);

            $document = app(ImportFunctionalDocument::class)->handle($admin, $project->id, 'Otros', (string) Str::uuid(), $preview['state'], []);
            $revision = $document->revisions()->sole();
            $content = app(RevisionContent::class);
            $tree = $content->read($revision);
            $equipment = collect($tree->sections[0]['equipments'])->keyBy('tag');
            $this->assertSame('Arranque común', $equipment['Pulsador']['description']);
            $this->assertSame('Paro línea', $equipment['PULSADOR']['description']);
            $this->assertSame('Arranque común', $equipment['Secuencia']['description']);
            $this->assertSame('Paro línea', $equipment['SECUENCIA']['description']);
            $this->assertSame('habilitar P3CA1XV01', $equipment['Selector']['description']);
            $this->assertSame('habilitar P3CA1XV02', $equipment['SELECTOR']['description']);
            $sequenceEquipment = collect($tree->sections)->firstWhere('family', $sequences->code)['equipments'];
            $this->assertEqualsCanonicalizing(['Krofta', 'Poseidon', 'Purgomat'], array_column($sequenceEquipment, 'description'));
            $this->assertCount(9, $revision->entries()->whereNotNull('normalized_tag')->pluck('normalized_tag')->unique());

            $state = $content->formState($tree->toArray());
            $equipmentPath = 'sections.'.array_key_first($state['sections']).'.data.equipments.'.$equipment['Selector']['id'];
            data_set($state, $equipmentPath.'.description', str_repeat('Habilitar ', 40));
            $revision = app(SaveRevision::class)->handle($revision, $admin, $revision->save_version, $state, []);
            $this->assertSame(2, $revision->save_version);

            data_set($state, $equipmentPath.'.description', '  HABILITAR   P3CA1XV02 ');
            $this->expectException(ValidationException::class);
            $this->expectExceptionMessage('Cette combinaison de tag et de description est déjà utilisée.');
            app(SaveRevision::class)->handle($revision, $admin, $revision->save_version, $state, []);
        } finally {
            fclose($file);
        }
    }

    public function test_a_tag_can_be_imported_again_after_deleting_its_document(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $project = Project::factory()->create();
        $type = app(SaveEquipment::class)->handle([
            'code' => 'VANNE-S', 'label' => 'Vanne de sécurité', 'section_code' => 'valve', 'rubric_selection' => [],
        ]);
        $state = ['sections' => [[
            'type' => 'valve',
            'data' => ['_tracking_id' => (string) Str::uuid(), 'equipments' => [[
                '_tracking_id' => (string) Str::uuid(), 'equipment_type_id' => $type->id, 'tag' => 'XV-100', 'rubrics' => [],
            ]]],
        ]]];

        $import = app(ImportFunctionalDocument::class);
        $original = $import->handle($admin, $project->id, 'Ancien fonctionnel', (string) Str::uuid(), $state, []);
        $this->assertTrue(app(DeleteDocument::class)->handle($original, $admin));

        $replacement = $import->handle($admin, $project->id, 'Nouveau fonctionnel', (string) Str::uuid(), $state, []);
        $this->assertDatabaseMissing('functional_documents', ['id' => $original->id]);
        $this->assertDatabaseHas('revision_elements', [
            'revision_id' => $replacement->revisions()->sole()->id,
            'normalized_tag' => 'xv-100',
        ]);
    }

    public function test_word_import_modal_shows_the_tags_and_locations_of_conflicting_equipments(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $project = Project::factory()->create();
        app(SaveEquipment::class)->handle([
            'code' => 'VANNE', 'label' => 'Vanne', 'section_code' => 'valve', 'rubric_selection' => [],
        ]);
        app(SaveEquipment::class)->handle([
            'code' => 'MOTEUR', 'label' => 'Moteur', 'section_code' => 'motor', 'rubric_selection' => [],
        ]);
        $longTag = str_repeat('X', 256);
        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true]);
        $word->addTitleStyle(2, ['bold' => true]);
        $body = $word->addSection();
        $body->addTitle('Válvulas', 1);
        $body->addTitle('XV-101 Vanne de remplissage', 2);
        $body->addTitle('Motores', 1);
        $body->addTitle('xv-101 Moteur de transfert', 2);
        $body->addTitle($longTag.' Autre équipement', 2);

        $file = tmpfile();
        try {
            (new Word2007($word))->save(stream_get_meta_data($file)['uri']);
            $upload = (new File('conflit.docx', $file))->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->call('mountAction', 'validateWordImport')
                ->fillForm(['project_id' => $project->id, 'title' => 'Import en conflit', 'accept_omissions' => true])
                ->callMountedAction()
                ->assertActionMounted('wordImportCreate')
                ->assertMountedActionModalSeeHtml('class="document-validation-card"')
                ->assertMountedActionModalSee('2 erreurs à corriger')
                ->assertMountedActionModalSee('xv-101 · Tag')
                ->assertMountedActionModalSee('Ce tag est déjà utilisé.')
                ->assertMountedActionModalSee('Moteurs · xv-101 · Moteur de transfert ↔ Valves · XV-101 · Vanne de remplissage')
                ->assertMountedActionModalSee($longTag.' · Tag')
                ->assertMountedActionModalSee('Tag trop long.');
        } finally {
            fclose($file);
        }

        $this->assertDatabaseCount('functional_documents', 0);
        $this->assertDatabaseCount('document_revisions', 0);
    }

    public function test_an_incompatible_type_rolls_back_the_document_and_first_revision(): void
    {
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['project_manager_id' => $manager->id]);
        $motor = app(SaveEquipment::class)->handle([
            'code' => 'MOTEUR', 'label' => 'Moteur', 'section_code' => 'motor', 'rubric_selection' => [],
        ]);
        $state = ['sections' => [[
            'type' => 'valve',
            'data' => ['_tracking_id' => (string) Str::uuid(), 'equipments' => [[
                '_tracking_id' => (string) Str::uuid(), 'equipment_type_id' => $motor->id, 'tag' => 'XV-100', 'rubrics' => [],
            ]]],
        ]]];

        $report = new RevisionValidationReport;
        try {
            app(ImportFunctionalDocument::class)->handle($manager, $project->id, 'Import invalide', (string) Str::uuid(), $state, [], report: $report);
            $this->fail('Le type incompatible doit être refusé.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Type incompatible', $exception->getMessage());
            $this->assertSame('XV-100', $report->errors[0]['tag']);
        }

        $this->assertDatabaseCount('functional_documents', 0);
        $this->assertDatabaseCount('document_revisions', 0);
    }

    public function test_import_requires_permission_to_create_in_the_selected_project(): void
    {
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['project_manager_id' => User::factory()->projectManager()->create()->id]);

        $this->expectException(AuthorizationException::class);

        app(ImportFunctionalDocument::class)->handle($manager, $project->id, 'Projet non affecté', (string) Str::uuid(), ['sections' => []], []);
    }

    public function test_invalid_archives_are_rejected(): void
    {
        $file = tmpfile();
        try {
            fwrite($file, 'Ce fichier ne contient pas un document Word.');

            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('Sélectionnez un document Word .docx valide.');
            app(PreviewFunctionalWordImport::class)->handle(stream_get_meta_data($file)['uri']);
        } finally {
            fclose($file);
        }
    }

    public function test_users_without_document_creation_permissions_cannot_import(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());

        Livewire::test(ListFunctionalDocuments::class)->assertActionHidden('importWord');
    }
}
