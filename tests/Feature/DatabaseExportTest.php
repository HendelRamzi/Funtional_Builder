<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DatabaseExportTest extends TestCase
{
    use DatabaseTruncation;

    public function test_the_command_only_issues_an_export_link_for_an_active_super_admin(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL est requis pour cet export.');
        }

        $this->freezeTime();
        $admin = User::factory()->superAdmin()->create();
        $engineer = User::factory()->engineer()->create();

        $link = $this->linkFor($admin);
        $this->artisan('database:export', ['email' => $admin->email])
            ->expectsOutput(url($link))
            ->assertSuccessful();

        $this->artisan('database:export', ['email' => $engineer->email])->assertFailed();
        $this->get($link)->assertRedirect(route('filament.admin.auth.login'));
        $this->actingAs($engineer)->get($link)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get($link)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.database-export', ['recipient' => $admin->id]))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_the_authenticated_recipient_can_download_the_database_as_sql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL est requis pour cet export.');
        }

        $this->freezeTime();
        $admin = User::factory()->superAdmin()->create([
            'email' => 'database-export@example.test',
            'remember_token' => 'private-remember-test',
        ]);
        $project = Project::factory()->create(['name' => "Projet d’essai ⚙️\nLigne 2", 'code' => 'EXPORT-TEST']);
        $document = FunctionalDocument::factory()->for($project)->create(['title' => 'Fonctionnel export']);
        DocumentRevision::factory()->for($document, 'document')->create([
            'metadata_snapshot' => ['title' => "Révision A\nLigne 2", 'project' => ['code' => $project->code]],
        ]);
        DB::table('sessions')->insert([
            'id' => 'private-session-test', 'payload' => 'transient session payload', 'last_activity' => 1,
        ]);

        $response = $this->actingAs($admin)->get($this->linkFor($admin));
        $response->assertOk()->assertDownload('functional-builder-'.now()->format('Y-m-d-His').'.sql');
        $file = $response->baseResponse->getFile()->getPathname();

        try {
            $sql = file_get_contents($file);
            $this->assertStringContainsString('CREATE TABLE `migrations`', $sql);
            $this->assertStringContainsString('INSERT INTO `users`', $sql);
            $this->assertStringContainsString('INSERT INTO `document_revisions`', $sql);
            $this->assertStringContainsString(bin2hex($project->name), $sql);
            $this->assertStringContainsString('CREATE TABLE `sessions`', $sql);
            $this->assertStringNotContainsString('INSERT INTO `sessions`', $sql);
            $this->assertStringNotContainsString(bin2hex('private-remember-test'), $sql);
            if ($destination = getenv('DATABASE_EXPORT_TEST_OUTPUT')) {
                copy($file, $destination);
            }
        } finally {
            unlink($file);
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            // The export needs committed fixtures; the next test must migrate its own fresh database.
            RefreshDatabaseState::$migrated = false;
        }
    }

    private function linkFor(User $admin): string
    {
        return URL::temporarySignedRoute('admin.database-export', now()->addMinutes(30), [
            'recipient' => $admin->id,
        ], absolute: false);
    }
}
