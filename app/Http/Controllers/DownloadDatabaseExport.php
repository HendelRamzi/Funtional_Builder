<?php

namespace App\Http\Controllers;

use App\Modules\AccessControl\Application\ExportMysqlDatabase;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class DownloadDatabaseExport
{
    public function __invoke(Request $request, string $recipient, ExportMysqlDatabase $export): BinaryFileResponse|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless($user->is_active && $user->isSuperAdmin() && (string) $user->getKey() === $recipient, 403);

        $path = tempnam(sys_get_temp_dir(), 'functional-builder-sql-');
        abort_if($path === false, 503, 'Impossible de préparer le fichier SQL.');
        try {
            $export->write($path);
            // The file was created and populated in this request, so PHP may have cached its previous size.
            clearstatcache(true, $path);

            return response()->download($path, 'functional-builder-'.now()->format('Y-m-d-His').'.sql', [
                'Content-Type' => 'application/sql',
                'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer',
            ])->deleteFileAfterSend(true);
        } catch (Throwable $exception) {
            unlink($path);
            report($exception);
            abort(503, 'Impossible de générer un export complet de la base MySQL.');
        }
    }
}
