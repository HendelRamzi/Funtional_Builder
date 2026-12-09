<?php

namespace Tests\Feature;

use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Verifie une vraie mise a niveau sans toucher a la base locale. */
class LegacyRevisionMigrationTest extends TestCase
{
    public function test_existing_drafts_references_comments_and_deletions_are_preserved(): void
    {
        $original = DB::getDefaultConnection();
        $mysqlDatabase = getenv('MYSQL_LEGACY_TEST_DATABASE');
        $connection = $mysqlDatabase === false || $mysqlDatabase === ''
            ? ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]
            : [...config('database.connections.mysql'), 'url' => null, 'database' => $mysqlDatabase];
        config(['database.connections.upgrade' => $connection]);
        DB::setDefaultConnection('upgrade');
        try {
            $schema = $connection['driver'] === 'mysql' ? $connection['database'] : null;
            $this->assertSame([], Schema::getTables($schema), 'The migration test requires an empty database.');
            $paths = array_map(fn ($path) => str_replace(base_path().DIRECTORY_SEPARATOR, '', $path), glob(database_path('migrations/*.php')));
            $old = array_values(array_filter($paths, fn ($path) => ! str_contains($path, '2026_12_08_')));
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'upgrade', '--path' => $old, '--force' => true]));
            $user = DB::table('users')->insertGetId(['name' => 'Auteur', 'email' => 'upgrade@example.test', 'password' => 'unused']);
            $project = DB::table('projects')->insertGetId(['name' => 'Projet', 'code' => 'P01', 'created_by' => $user]);
            $document = DB::table('functional_documents')->insertGetId(['project_id' => $project, 'title' => 'Ancien fonctionnel', 'created_by' => $user, 'updated_by' => $user]);
            $sid = (string) Str::uuid();
            $eid = (string) Str::uuid();
            $rid = (string) Str::uuid();
            $definition = ['id' => 999, 'label' => 'Enclavamientos', 'groups' => []];
            $type = ['id' => 'missing-type', 'code' => 'VAN', 'label' => 'Vanne', 'family' => 'valve', 'rubrics' => [$definition]];
            $reference = ['schema_version' => 1, 'sections' => [['id' => $sid, 'family' => 'valve', 'label' => 'Valves', 'equipments' => [['id' => $eid, 'source_key' => 'missing-type', 'type' => $type, 'tag' => 'XV-101', 'description' => 'Initiale', 'rubrics' => [['id' => $rid, 'source_key' => '999', 'definition' => $definition, 'content' => []]]]]]]];
            $draft = DB::table('document_drafts')->insertGetId(['functional_document_id' => $document, 'version' => 3, 'reference_content' => json_encode($reference), 'reference_initialized_at' => now(), 'lock_owner_id' => $user, 'lock_token' => (string) Str::uuid(), 'lock_expires_at' => now()->addHour()]);
            DB::table('document_sections')->insert(['id' => $sid, 'draft_id' => $draft, 'family_code' => 'valve', 'label' => 'Valves', 'position' => 0]);
            DB::table('document_equipments')->insert(['id' => $eid, 'draft_id' => $draft, 'section_id' => $sid, 'source_type_key' => 'missing-type', 'type_snapshot' => json_encode($type), 'tag' => 'XV-101', 'normalized_tag' => 'xv-101', 'description' => 'Modifiée', 'position' => 0]);
            DB::table('document_rubrics')->insert(['id' => $rid, 'draft_id' => $draft, 'equipment_id' => $eid, 'source_rubric_key' => '999', 'position' => 0, 'definition_snapshot' => json_encode($definition), 'content' => '[]', 'deleted_at' => now(), 'deleted_by' => $user, 'deleted_individually' => true]);
            $thread = (string) Str::uuid();
            $message = (string) Str::uuid();
            DB::table('document_comment_threads')->insert(['id' => $thread, 'draft_id' => $draft, 'equipment_id' => $eid, 'created_by' => $user]);
            DB::table('document_comment_messages')->insert(['id' => $message, 'thread_id' => $thread, 'author_id' => $user, 'body' => 'Message conservé']);
            $new = array_values(array_filter($paths, fn ($path) => str_contains($path, '2026_12_08_')));
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'upgrade', '--path' => $new, '--force' => true]));
            $revision = DocumentRevision::firstOrFail();
            $store = app(RevisionStore::class);
            $this->assertSame(3, $revision->save_version);
            $this->assertSame('Initiale', $store->reference($revision)['sections'][0]['equipments'][0]['description']);
            $tree = $store->read($revision)->toArray();
            $this->assertSame('Modifiée', $tree['sections'][0]['equipments'][0]['description']);
            $this->assertNotNull($tree['sections'][0]['equipments'][0]['rubrics'][0]['deleted_at']);
            $this->assertSame($rid, $tree['sections'][0]['equipments'][0]['rubrics'][0]['id']);
            $this->assertDatabaseHas('document_comment_messages', ['id' => $message, 'body' => 'Message conservé']);
            $this->assertFalse(Schema::hasTable('document_drafts'));
            $this->assertFalse(Schema::hasTable('legacy_document_drafts'));
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('upgrade');
        }
    }
}
