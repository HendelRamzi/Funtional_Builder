<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentExport;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnexpectedValueException;

final class ExportRevisionToWord
{
    public function __construct(private RevisionStore $store, private WordExportContent $content) {}

    public function download(DocumentRevision $revision, User $actor): StreamedResponse
    {
        $disk = config('filesystems.word_disk');
        $path = 'word-exports/'.$revision->id.'/'.Str::uuid().'.docx';
        $storage = Storage::disk($disk);
        $stored = false;

        try {
            [$export, $filename] = DB::transaction(function () use ($revision, $actor, $disk, $path, $storage, &$stored): array {
                $revision = DocumentRevision::query()->lockForUpdate()->findOrFail($revision->id);
                Gate::forUser($actor)->authorize('view', $revision);

                $project = $revision->document->project;
                $template = $project->currentWordTemplate()->first()
                    ?? throw new UnexpectedValueException(__('Ce projet ne possède pas encore de modèle Word.'));
                $contents = Storage::disk($template->storage_disk)->get($template->path);
                if (! is_string($contents) || hash('sha256', $contents) !== $template->checksum) {
                    throw new UnexpectedValueException(__('Le modèle Word enregistré est indisponible ou endommagé.'));
                }

                $title = $revision->metadata_snapshot['title'] ?? $revision->document->title;
                $metadata = [
                    'document_name' => $title,
                    'revision' => $revision->label,
                    'revision_date' => ($revision->published_at ?? $revision->created_at)->format('d/m/Y'),
                    'client_name' => $template->client_name ?? '',
                    'ref' => $template->reference ?? '',
                    'code' => $revision->metadata_snapshot['project']['code'] ?? $project->code,
                ];
                $reference = $revision->hasComparisonReference() ? $this->store->reference($revision) : null;
                $tree = $this->store->read($revision, withDeletions: $reference !== null, reference: $reference);
                $paragraphs = $this->content->paragraphs($tree, $reference);
                $checksum = WordExportPackage::withCopy($contents, function (string $temporary) use ($metadata, $revision, $paragraphs, $storage, $path, &$stored): string {
                    $word = new WordExportPackage($temporary);
                    $word->render($temporary, $metadata, $this->history($revision), $paragraphs);
                    $stream = fopen($temporary, 'rb');
                    if ($stream === false) {
                        throw new UnexpectedValueException(__('Impossible de générer le document Word.'));
                    }
                    try {
                        $stored = $storage->put($path, $stream, 'private');
                        if (! $stored) {
                            throw new UnexpectedValueException(__('Impossible d’enregistrer le document Word.'));
                        }
                    } finally {
                        fclose($stream);
                    }

                    return hash_file('sha256', $temporary);
                });

                $export = DocumentExport::create([
                    'revision_id' => $revision->id,
                    'template_version' => 'project-'.$template->project_id.'-v'.$template->version,
                    'renderer_version' => 'word-3',
                    'storage_disk' => $disk,
                    'path' => $path,
                    'checksum' => $checksum,
                    'created_by' => $actor->id,
                ]);

                return [$export, 'Descriptivo funcional - '.ucfirst(str_replace('-', ' ', Str::limit(Str::slug($title) ?: 'document', 120, ''))).' - Rev'.$revision->label.'.docx'];
            });
        } catch (Throwable $exception) {
            if ($stored) {
                $storage->delete($path);
            }
            throw $exception;
        }

        return Storage::disk($export->storage_disk)->download($export->path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function history(DocumentRevision $revision): array
    {
        $entries = $revision->document->revisions()->where('status', 'published')
            ->where('id', '<', $revision->id)->orderBy('id')->get()->push($revision);

        return $entries->map(fn (DocumentRevision $entry): array => [
            'history_revision' => $entry->label,
            'history_description' => $entry->publication_comment ?? match ($entry->status) {
                'draft' => __('Brouillon'),
                'submitted' => __('En attente'),
                default => '',
            },
        ])->all();
    }
}
