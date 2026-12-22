<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\WordExportSettings;
use App\Filament\Pages\WordTemplateSettings;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\FunctionalDocuments\Application\ExportRevisionToWord;
use App\Modules\FunctionalDocuments\Application\ReorderSectionCatalogue;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentExport;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\Projects\Application\DetachProjectWordTemplate;
use App\Modules\Projects\Application\SaveProjectWordTemplate;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use UnexpectedValueException;
use ZipArchive;

class WordExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function test_a_project_manager_can_set_a_template_and_an_assigned_engineer_can_export_a_historical_revision(): void
    {
        Storage::fake('local');
        $manager = User::factory()->projectManager()->create();
        $engineer = User::factory()->engineer()->create();
        $project = Project::factory()->create(['project_manager_id' => $manager->id, 'code' => 'CURRENT']);
        $otherProject = Project::factory()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($manager);

        $model = $this->template();
        Livewire::test(WordExportSettings::class)
            ->assertSee('Gérer les modèles Word')
            ->assertSee(WordTemplateSettings::getUrl(), false)
            ->assertDontSee($project->name);

        Livewire::test(WordTemplateSettings::class)
            ->assertActionHasUrl('back', WordExportSettings::getUrl())
            ->assertCanSeeTableRecords([$project])
            ->assertCanNotSeeTableRecords([$otherProject])
            ->callTableAction('uploadWordTemplate', $project, data: [
                'template' => UploadedFile::fake()->createWithContent('Floculante.docx', $model),
                'client_name' => 'Client & Cie',
                'reference' => 'R-25',
            ])->assertHasNoErrors();

        $updated = app(SaveProjectWordTemplate::class)->save($project, $manager,
            UploadedFile::fake()->createWithContent('Floculante-v2.docx', $model), 'Client & Cie', 'R-26');
        $this->assertSame(2, $updated->version);
        $this->assertTrue(Storage::disk('local')->exists($project->wordTemplates()->where('version', 1)->sole()->path));

        $document = FunctionalDocument::factory()->for($project)->create(['title' => 'Titre courant']);
        $document->engineers()->attach($engineer, ['assigned_by' => $manager->id]);
        $published = DocumentRevision::factory()->for($document, 'document')->create([
            'metadata_snapshot' => ['title' => 'Floculante & historique', 'project' => ['code' => 'ORIGINAL']],
            'status' => 'published',
        ]);
        $published->forceFill(['publication_comment' => 'Version initiale'])->save();
        $draft = DocumentRevision::factory()->for($document, 'document')->create([
            'sequence_number' => 1,
            'base_revision_id' => $published->id,
        ]);

        $rubric = app(SaveRubric::class)->handle([
            'label' => 'Condiciones', 'section_scope' => 'all',
            'definition' => ['groups' => [
                ['key' => 'paragraph', 'allowed_blocks' => ['paragraph']],
                ['key' => 'sequence', 'label' => 'Marcha', 'allowed_blocks' => ['nested_list'], 'max_depth' => 3],
                ['key' => 'ordered', 'label' => 'Orden', 'allowed_blocks' => ['numbered_list']],
            ]],
        ]);
        $equipment = app(SaveEquipment::class)->handle([
            'code' => 'XV', 'label' => 'Vanne', 'section_code' => 'valve',
            'rubric_selection' => [['rubric_id' => $rubric->id]],
        ]);
        $type = app(GetEquipmentConfigurations::class)->all()[$equipment->id];
        $historical = $this->tree('XV-101', $type);
        $historical['sections'][0]['equipments'][0]['rubrics'][] = [
            'id' => (string) Str::uuid(), 'source_key' => (string) EquipmentText::ID,
            'definition' => EquipmentText::definition(), 'content' => [EquipmentText::GROUP => [[
                'type' => 'paragraph', 'data' => ['id' => (string) Str::uuid(), 'text' => 'Nota directa del equipo.'],
            ]]],
        ];
        $historical['sections'][] = [
            'id' => (string) Str::uuid(), 'family' => 'otros', 'label' => 'Autres historiques', 'equipments' => [],
        ];
        app(RevisionStore::class)->write($published, $historical, $engineer, journal: false);
        $ids = DocumentSectionType::query()->inCatalogueOrder()->pluck('id')->map(strval(...))->all();
        $reordered = $ids;
        $firstId = array_pop($reordered);
        $this->assertTrue(app(ReorderSectionCatalogue::class)->handle($engineer, $ids, [$firstId, ...$reordered]));
        $this->assertDatabaseHas('revision_elements', [
            'revision_id' => $published->id, 'element_id' => $historical['sections'][0]['id'], 'position' => 0,
        ]);
        app(RevisionStore::class)->write($draft, $this->tree('XV-202', $type), $engineer, journal: false);
        $this->actingAs($engineer);
        $this->get(WordExportSettings::getUrl(panel: 'admin'))->assertForbidden();
        $this->get(WordTemplateSettings::getUrl(panel: 'admin'))->assertForbidden();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id, 'revision' => $published->id])
            ->callAction('exportWord')->assertFileDownloaded('Descriptivo funcional - Floculante historique - RevA.docx');

        $export = DocumentExport::query()->sole();
        $this->assertSame($published->id, (int) $export->revision_id);
        $this->assertSame('project-'.$project->id.'-v2', $export->template_version);
        $storage = Storage::disk('local');
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($storage->path($export->path)));
        try {
            $xml = $archive->getFromName('word/document.xml');
            $this->assertStringContainsString('Floculante &amp; historique', $xml);
            $this->assertStringContainsString('XV-101', $xml);
            $this->assertStringContainsString('Nota directa del equipo.', $xml);
            $this->assertLessThan(strpos($xml, 'Nota directa del equipo.'), strpos($xml, 'XV-101'));
            $this->assertLessThan(strpos($xml, 'Condiciones'), strpos($xml, 'Nota directa del equipo.'));
            $this->assertStringNotContainsString('Texte d’équipement', $xml);
            $this->assertStringContainsString('Autres historiques', $xml);
            $documentXml = new DOMDocument;
            $this->assertTrue($documentXml->loadXML($xml));
            $xpath = new DOMXPath($documentXml);
            $xpath->registerNamespace('w', self::W);
            $headings = [];
            foreach ($xpath->query('//w:p[w:pPr/w:pStyle[@w:val="Heading1"]]') as $heading) {
                $headings[] = $heading->textContent;
            }
            $sectionLabels = DocumentSectionType::options();
            $sectionLabels['valve'] = $historical['sections'][0]['label'];
            $sectionLabels['otros'] = 'Autres historiques';
            $this->assertSame(array_values($sectionLabels), $headings);
            $this->assertLessThan(strpos($xml, 'XV-101'), strpos($xml, 'Autres historiques'));
            $this->assertStringNotContainsString('w:color w:val="FF0000"', $xml);
            $this->assertStringNotContainsString('w:strike w:val="1"', $xml);
            $this->assertStringNotContainsString('XV-202', $xml);
            $this->assertStringNotContainsString('Version initiale', $xml);
            $this->assertStringContainsString('Palier 3', $xml);
            $this->assertStringContainsString('Premier point', $xml);
            $this->assertStringContainsString('w:lvlText w:val="%1."', $archive->getFromName('word/numbering.xml'));
            $this->assertStringContainsString('w:ilvl w:val="2"', $xml);
            $this->assertStringContainsString('A &lt; B', $xml);
            $this->assertStringContainsString('<w:br', $xml);
            $this->assertStringContainsString('TOC', $xml);
            $this->assertStringNotContainsString('fb_functional_body', $xml);
            $this->assertStringNotContainsString('${section_name}', $xml);
            $header = '';
            for ($part = 0; $part < $archive->numFiles; $part++) {
                if (preg_match('~^word/header\d*\.xml$~', $archive->getNameIndex($part))) {
                    $header .= $archive->getFromIndex($part);
                }
            }
            $this->assertStringContainsString('ORIGINAL', $header);
            $this->assertStringContainsString('R-26', $header);
            $this->assertStringNotContainsString('CURRENT', $header);
            $this->assertStringContainsString('Client &amp; Cie', $header);
            $this->assertSame($export->checksum, hash_file('sha256', $storage->path($export->path)));
        } finally {
            $archive->close();
        }

        if ($path = getenv('WORD_EXPORT_TEST_OUTPUT')) {
            copy($storage->path($export->path), $path);
        }

        Livewire::test(Dashboard::class)->assertSee('Télécharger le Word')
            ->callAction('downloadPublication', arguments: ['revision' => $published->id])
            ->assertFileDownloaded('Descriptivo funcional - Floculante historique - RevA.docx');
    }

    public function test_export_marks_added_and_deleted_content_without_replacing_its_word_style(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $base = DocumentRevision::factory()->create(['status' => 'published', 'publication_comment' => 'Version initiale']);
        $project = $base->document->project;
        app(SaveProjectWordTemplate::class)->save($project, $admin, UploadedFile::fake()->createWithContent('model.docx', $this->template()), null, null);

        $type = ['id' => 101, 'section_code' => 'valve', 'rubrics' => [[
            'id' => 102, 'label' => 'Condiciones', 'groups' => [
                ['key' => 'paragraph', 'label' => null],
                ['key' => 'sequence', 'label' => 'Marcha'],
            ],
        ]]];
        $tree = $this->tree('XV-101', $type);
        $tree['sections'][0]['equipments'][] = $this->tree('XV-202', $type)['sections'][0]['equipments'][0];
        $store = app(RevisionStore::class);
        $store->write($base, $tree, $admin, journal: false);

        $draft = DocumentRevision::factory()->for($base->document, 'document')->create([
            'base_revision_id' => $base->id, 'sequence_number' => 1, 'save_version' => 1,
        ]);
        $store->write($draft, $tree, $admin, journal: false);
        $tree['sections'][0]['equipments'][1]['deleted_at'] = now()->toIso8601String();
        $tree['sections'][0]['equipments'][] = $this->tree('XV-303', $type)['sections'][0]['equipments'][0];
        $items = &$tree['sections'][0]['equipments'][0]['rubrics'][0]['content']['sequence'][0]['data']['items'];
        $items[0]['children'][0]['deleted_at'] = now()->toIso8601String();
        $items[] = ['id' => (string) Str::uuid(), 'text' => 'Nouvelle condition'];
        unset($items);
        $store->write($draft, $tree, $admin);

        app(ExportRevisionToWord::class)->download($draft, $admin);
        $export = DocumentExport::query()->sole();
        $archive = new ZipArchive;
        $this->assertTrue($archive->open(Storage::disk('local')->path($export->path)));
        $xml = new DOMDocument;
        try {
            $this->assertTrue($xml->loadXML($archive->getFromName('word/document.xml')));
        } finally {
            $archive->close();
        }

        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', self::W);
        $this->assertSame(1.0, $xpath->evaluate('count(//w:body/w:p[contains(., "Version initiale")])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//w:body/w:p[contains(., "Brouillon")])'));
        $added = '//w:body/w:p[contains(., "XV-303")]';
        $deleted = '//w:body/w:p[contains(., "XV-202")]';
        foreach ([$added, $deleted] as $heading) {
            $this->assertSame('Heading2', $xpath->evaluate("string($heading/w:pPr/w:pStyle/@w:val)"));
            $this->assertSame('FF0000', $xpath->evaluate("string($heading/w:r/w:rPr/w:color/@w:val)"));
        }
        $this->assertSame('', $xpath->evaluate("string($added/w:r/w:rPr/w:strike/@w:val)"));
        $this->assertSame('1', $xpath->evaluate("string($deleted/w:r/w:rPr/w:strike/@w:val)"));
        $this->assertSame('', $xpath->evaluate('string(//w:body/w:p[contains(., "XV-101")]/w:r/w:rPr/w:color/@w:val)'));

        $this->assertSame(2.0, $xpath->evaluate('count(//w:body/w:p[contains(., "Palier 3")][w:pPr/w:numPr/w:ilvl[@w:val="2"]][w:r/w:rPr/w:strike[@w:val="1"]])'));
        $this->assertSame('FF0000', $xpath->evaluate('string(//w:body/w:p[contains(., "Nouvelle condition")]/w:r/w:rPr/w:color/@w:val)'));
    }

    public function test_export_compares_modified_titles_paragraphs_and_list_items_in_their_original_styles(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $base = DocumentRevision::factory()->create(['status' => 'published']);
        app(SaveProjectWordTemplate::class)->save(
            $base->document->project, $admin, UploadedFile::fake()->createWithContent('model.docx', $this->template()), null, null,
        );

        $type = ['id' => 101, 'section_code' => 'valve', 'rubrics' => [[
            'id' => 102, 'label' => 'Condiciones', 'groups' => [
                ['key' => 'paragraph', 'label' => null],
                ['key' => 'sequence', 'label' => 'Marcha'],
            ],
        ]]];
        $tree = $this->tree('MS332', $type);
        $equipment = &$tree['sections'][0]['equipments'][0];
        $equipment['description'] = 'Motor SO4';
        $content = &$equipment['rubrics'][0]['content'];
        $content['paragraph'][0]['data']['text'] = 'A < B';
        $items = &$content['sequence'][0]['data']['items'];
        $items = [
            ['id' => (string) Str::uuid(), 'text' => 'Apertura manual de válvula'],
            ['id' => (string) Str::uuid(), 'text' => 'Purgar el depósito'],
            ['id' => (string) Str::uuid(), 'text' => 'Línea retirada'],
        ];

        $store = app(RevisionStore::class);
        $store->write($base, $tree, $admin, journal: false);
        $draft = DocumentRevision::factory()->for($base->document, 'document')->create([
            'base_revision_id' => $base->id, 'sequence_number' => 1, 'save_version' => 1,
        ]);
        $store->write($draft, $tree, $admin, journal: false);

        $equipment['tag'] = 'P3SC2MC01';
        $content['paragraph'][0]['data']['text'] = 'B > C';
        $items[0]['text'] = 'Apertura automática de válvula';
        $items[1]['text'] = 'Arrancar bomba secundaria';
        $items[2]['deleted_at'] = now()->toIso8601String();
        $items[] = ['id' => (string) Str::uuid(), 'text' => 'Línea insertada'];
        unset($equipment, $content, $items);
        $store->write($draft, $tree, $admin);

        app(ExportRevisionToWord::class)->download($draft, $admin);
        $archive = new ZipArchive;
        $this->assertTrue($archive->open(Storage::disk('local')->path(DocumentExport::query()->sole()->path)));
        $xml = new DOMDocument;
        try {
            $this->assertTrue($xml->loadXML($archive->getFromName('word/document.xml')));
        } finally {
            $archive->close();
        }

        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', self::W);
        $title = '//w:body/w:p[w:pPr/w:pStyle[@w:val="Heading2"]]';
        $this->assertSame('MS332 P3SC2MC01 Motor SO4', trim($xpath->evaluate("string($title)")));
        $this->assertSame(1.0, $xpath->evaluate("count($title/w:r[w:t='MS332'][w:rPr/w:color[@w:val='FF0000']][w:rPr/w:strike[@w:val='1']])"));
        $this->assertSame(1.0, $xpath->evaluate("count($title/w:r[w:t='P3SC2MC01'][w:rPr/w:color[@w:val='FF0000']][not(w:rPr/w:strike[@w:val='1'])])"));
        $this->assertSame(1.0, $xpath->evaluate("count($title/w:r[w:t[normalize-space(.)='Motor SO4']][not(w:rPr/w:color)])"));

        $paragraph = '//w:body/w:p[w:r/w:t="A < B"]';
        $this->assertSame('A < B B > C', $xpath->evaluate("string($paragraph)"));
        $this->assertSame(1.0, $xpath->evaluate("count($paragraph/w:r[w:t='A < B'][w:rPr/w:strike[@w:val='1']])"));
        $this->assertSame(1.0, $xpath->evaluate("count($paragraph/w:r[w:t='B > C'][w:rPr/w:color[@w:val='FF0000']])"));

        $partial = '//w:body/w:p[w:pPr/w:numPr][w:r/w:t="manual"]';
        $this->assertSame('Apertura manual automática de válvula', $xpath->evaluate("string($partial)"));
        $this->assertSame(1.0, $xpath->evaluate("count($partial/w:r[w:t='manual'][w:rPr/w:strike[@w:val='1']])"));
        $this->assertSame(1.0, $xpath->evaluate("count($partial/w:r[w:t='automática'][w:rPr/w:color[@w:val='FF0000']][not(w:rPr/w:strike[@w:val='1'])])"));
        $this->assertSame(1.0, $xpath->evaluate("count($partial/w:r[w:t=' de válvula'][not(w:rPr/w:color)])"));

        foreach (['Purgar el depósito' => 'Arrancar bomba secundaria', 'Línea retirada' => 'Línea insertada'] as $old => $new) {
            $oldLine = "//w:body/w:p[w:pPr/w:numPr][w:r[w:t='$old'][w:rPr/w:color[@w:val='FF0000']][w:rPr/w:strike[@w:val='1']]]";
            $this->assertSame($old, $xpath->evaluate("string($oldLine)"));
            $next = "$oldLine/following-sibling::*[1][self::w:p][w:pPr/w:numPr]";
            $this->assertSame($new, $xpath->evaluate("string($next)"));
            $this->assertSame(1.0, $xpath->evaluate("count($next/w:r[w:t='$new'][w:rPr/w:color[@w:val='FF0000']][not(w:rPr/w:strike[@w:val='1'])])"));
        }
    }

    public function test_detaching_the_active_template_keeps_its_history_and_does_not_restore_an_older_version(): void
    {
        Storage::fake('local');
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['project_manager_id' => $manager->id]);
        $save = app(SaveProjectWordTemplate::class);
        $model = $this->template();
        $first = $save->save($project, $manager, UploadedFile::fake()->createWithContent('v1.docx', $model), null, null);
        $active = $save->save($project, $manager, UploadedFile::fake()->createWithContent('v2.docx', $model), null, null);

        $this->assertFalse(app(DetachProjectWordTemplate::class)->detach($project, $manager, $first->id));
        $this->assertTrue($project->currentWordTemplate()->first()->is($active));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($manager);
        Livewire::test(WordTemplateSettings::class)
            ->callTableAction('detachWordTemplate', $project)
            ->assertHasNoErrors()
            ->assertSee('Aucun modèle')
            ->assertTableActionHidden('detachWordTemplate', $project);

        $this->assertNull($project->currentWordTemplate()->first());
        $this->assertNotNull($active->fresh()->detached_at);
        $this->assertSame(2, $project->wordTemplates()->count());
        Storage::disk('local')->assertExists([$first->path, $active->path]);

        $replacement = $save->save($project, $manager, UploadedFile::fake()->createWithContent('v3.docx', $model), null, null);
        $this->assertSame(3, $replacement->version);
        $this->assertTrue($project->currentWordTemplate()->first()->is($replacement));
    }

    public function test_invalid_template_cannot_replace_the_active_version(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $project = Project::factory()->create();
        $save = app(SaveProjectWordTemplate::class);
        $save->save($project, $admin, UploadedFile::fake()->createWithContent('model.docx', $this->template()), null, null);

        try {
            $save->save($project, $admin, UploadedFile::fake()->createWithContent('bad.docx', $this->template(withSection: false)), null, null);
            $this->fail('A template without a section prototype was accepted.');
        } catch (UnexpectedValueException $error) {
            $this->assertStringContainsString('fb_section', $error->getMessage());
        }

        $this->assertSame(1, $project->currentWordTemplate()->sole()->version);
        $this->assertCount(1, Storage::disk('local')->allFiles('word-templates'));
    }

    public function test_export_enforces_revision_access_server_side(): void
    {
        Storage::fake('local');
        $revision = DocumentRevision::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ExportRevisionToWord::class)->download($revision, User::factory()->engineer()->create());
    }

    private function tree(string $tag, array $type): array
    {
        $rubric = collect($type['rubrics'])->first(fn (array $rubric): bool => $rubric['id'] !== EquipmentText::ID);

        return ['sections' => [[
            'id' => (string) Str::uuid(), 'family' => 'valve', 'label' => 'Válvulas',
            'equipments' => [[
                'id' => (string) Str::uuid(), 'source_key' => (string) $type['id'],
                'tag' => $tag, 'description' => 'Válvula de test', 'type' => $type,
                'rubrics' => [[
                    'id' => (string) Str::uuid(), 'source_key' => (string) $rubric['id'],
                    'definition' => $rubric,
                    'content' => [
                        'paragraph' => [['type' => 'paragraph', 'data' => ['id' => (string) Str::uuid(), 'text' => "A < B\nRetour"]]],
                        'ordered' => [['type' => 'numbered_list', 'data' => ['id' => (string) Str::uuid(), 'items' => [[
                            'id' => (string) Str::uuid(), 'text' => 'Premier point',
                        ]]]]],
                        'sequence' => [['type' => 'nested_list', 'data' => ['id' => (string) Str::uuid(), 'items' => [[
                            'id' => (string) Str::uuid(), 'text' => 'Palier 1', 'children' => [[
                                'id' => (string) Str::uuid(), 'text' => 'Palier 2', 'children' => [[
                                    'id' => (string) Str::uuid(), 'text' => 'Palier 3',
                                ]],
                            ]],
                        ]]]]],
                    ],
                ]],
            ]],
        ]]];
    }

    private function template(bool $withSection = true): string
    {
        if ($withSection && ($path = getenv('WORD_EXPORT_TEST_TEMPLATE'))) {
            return file_get_contents($path);
        }

        $root = 'xmlns:w="'.self::W.'"';
        $runs = fn (string $text): string => '<w:r><w:t xml:space="preserve">'
            .preg_replace('/\$\{([a-z0-9_]+)\}/', '${</w:t></w:r><w:r><w:t>$1</w:t></w:r><w:r><w:t xml:space="preserve">}', $text)
            .'</w:t></w:r>';
        $p = fn (string $text): string => '<w:p>'.$runs($text).'</w:p>';
        $bookmark = fn (int $id, string $name): string => '<w:bookmarkStart w:id="'.$id.'" w:name="fb_'.$name.'"/>';
        $end = fn (int $id): string => '<w:bookmarkEnd w:id="'.$id.'"/>';
        $fields = [
            'section' => '${section_name}', 'equipment' => '${equipment_tag} ${equipment_description}',
            'rubric' => '${rubric_name}', 'block_title' => '${block_title}',
            'paragraph' => '${paragraph_text}', 'list_0' => '${list_item_level_0}',
            'list_1' => '${list_item_level_1}', 'list_2' => '${list_item_level_2}',
        ];
        $body = $p('${document_name} ${revision} ${revision_date}')
            .'<w:sdt><w:sdtContent><w:p><w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            .'<w:r><w:instrText> TOC </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            .$runs('${section_name}').'</w:p><w:p>'.$runs('${equipment_tag}')
            .'<w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:sdtContent></w:sdt>'
            .'<w:p>'.$bookmark(1, 'change_entry').$runs('${history_revision} ${history_description}').$end(1).'</w:p>';
        foreach (array_keys($fields) as $index => $key) {
            $properties = $index < 4 ? '<w:pPr><w:pStyle w:val="Heading'.($index + 1).'"/></w:pPr>' : '';
            if (str_starts_with($key, 'list_')) {
                $properties = '<w:pPr><w:numPr><w:ilvl w:val="'.substr($key, -1).'"/><w:numId w:val="1"/></w:numPr></w:pPr>';
            }
            $body .= '<w:p>'.$properties.($index === 0 ? $bookmark(2, 'functional_body') : '')
                .($index !== 0 || $withSection ? $bookmark($index + 3, $key) : '')
                .$runs($fields[$key]).$end($index + 3).($index === 7 ? $end(2) : '').'</w:p>';
        }
        $levels = '';
        for ($level = 0; $level < 3; $level++) {
            $levels .= '<w:lvl w:ilvl="'.$level.'"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/></w:lvl>';
        }
        $parts = [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>', '_rels/.rels' => '<Relationships/>',
            'word/document.xml' => '<w:document '.$root.'><w:body>'.$body.'</w:body></w:document>',
            'word/header1.xml' => '<w:hdr '.$root.'>'.$p('${document_name} ${client_name} ${ref} ${code}').'</w:hdr>',
            'word/settings.xml' => '<w:settings '.$root.'/>',
            'word/numbering.xml' => '<w:numbering '.$root.'><w:abstractNum w:abstractNumId="1">'.$levels.'</w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="1"/></w:num></w:numbering>',
        ];
        $path = tempnam(sys_get_temp_dir(), 'test-word-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}
