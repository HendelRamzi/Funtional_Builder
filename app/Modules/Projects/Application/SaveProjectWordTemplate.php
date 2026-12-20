<?php

namespace App\Modules\Projects\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Application\ReadFunctionalDocx;
use App\Modules\FunctionalDocuments\Application\WordExportPackage;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Projects\Infrastructure\Eloquent\ProjectWordTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

final class SaveProjectWordTemplate
{
    public function save(Project $project, User $actor, UploadedFile $file, ?string $client, ?string $reference): ProjectWordTemplate
    {
        Gate::forUser($actor)->authorize('update', $project);
        if (strtolower($file->getClientOriginalExtension()) !== 'docx' || $file->getSize() > ReadFunctionalDocx::MAX_KILOBYTES * 1024) {
            throw new UnexpectedValueException(__('Sélectionnez un document Word .docx valide.'));
        }

        $contents = $file->get();
        if (! is_string($contents) || strlen($contents) > ReadFunctionalDocx::MAX_KILOBYTES * 1024) {
            throw new UnexpectedValueException(__('Sélectionnez un document Word .docx valide.'));
        }
        WordExportPackage::withCopy($contents, fn (string $path): WordExportPackage => new WordExportPackage($path));

        $disk = config('filesystems.word_disk');
        $storage = Storage::disk($disk);
        $path = 'word-templates/'.$project->getKey().'/'.Str::uuid().'.docx';
        if (! $storage->put($path, $contents, 'private')) {
            throw new UnexpectedValueException(__('Impossible d’enregistrer le modèle Word.'));
        }

        try {
            return DB::transaction(function () use ($project, $actor, $file, $client, $reference, $disk, $path, $contents): ProjectWordTemplate {
                $locked = Project::query()->lockForUpdate()->findOrFail($project->getKey());
                Gate::forUser($actor)->authorize('update', $locked);

                return $locked->wordTemplates()->create([
                    'version' => $locked->wordTemplates()->max('version') + 1,
                    'name' => Str::limit($file->getClientOriginalName(), 255, ''),
                    'client_name' => $client,
                    'reference' => $reference,
                    'storage_disk' => $disk,
                    'path' => $path,
                    'checksum' => hash('sha256', $contents),
                    'created_by' => $actor->id,
                ]);
            });
        } catch (Throwable $exception) {
            $storage->delete($path);
            throw $exception;
        }
    }
}
