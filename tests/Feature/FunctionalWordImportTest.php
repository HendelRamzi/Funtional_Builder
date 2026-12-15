<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use Database\Seeders\ContentConfigurationSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Testing\File;
use Livewire\Livewire;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007;
use Tests\TestCase;
use UnexpectedValueException;

class FunctionalWordImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_word_document_is_previewed_as_the_actual_form_state_without_creating_records(): void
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
        $alarm = $body->addTextRun();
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
            Livewire::test(ListFunctionalDocuments::class)
                ->callAction('importWord', data: ['document' => $upload])
                ->assertHasNoErrors()
                ->assertActionMounted('wordImportPreview')
                ->assertMountedActionModalSee('XV-101')
                ->assertMountedActionModalSee('État du formulaire');
            $this->assertDatabaseCount('functional_documents', 0);
            $this->assertDatabaseCount('document_revisions', 0);

            $revision = DocumentRevision::factory()->create();
            $this->assertSame('XV-101', app(RevisionContent::class)->fromForm($revision, $state, [], $admin)->sections[0]['equipments'][0]['tag']);
        } finally {
            fclose($file);
        }
    }

    public function test_ambiguous_types_are_reported_instead_of_assigned(): void
    {
        foreach (['VANNE-A', 'VANNE-B'] as $code) {
            app(SaveEquipment::class)->handle([
                'code' => $code, 'label' => $code, 'section_code' => 'valve', 'rubric_selection' => [],
            ]);
        }
        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true]);
        $body = $word->addSection();
        $body->addText('Valves');
        $table = $body->addTable();
        $table->addRow();
        $table->addCell()->addText('XV-200');
        $table->addCell()->addText('Vanne à identifier');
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
            $this->assertContains('Type d’équipement à confirmer pour XV-200.', $result['warnings']);
            $this->assertContains('Section non reconnue « Instrumentation hors catalogue ».', $result['warnings']);
        } finally {
            fclose($file);
        }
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
