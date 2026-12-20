<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CreateDatabaseExportLink extends Command
{
    protected $signature = 'database:export {email : Compte Super Admin qui pourra télécharger le fichier}';

    protected $description = 'Crée un lien temporaire pour exporter la base MySQL';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->error('Cette commande nécessite une connexion MySQL.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user?->is_active || ! $user->isSuperAdmin()) {
            $this->error('Le compte indiqué doit être un Super Admin actif.');

            return self::FAILURE;
        }

        $path = URL::temporarySignedRoute('admin.database-export', now()->addMinutes(30), [
            'recipient' => $user->getKey(),
        ], absolute: false);

        $this->info('Lien valable 30 minutes. Connectez-vous avec le compte indiqué pour télécharger le fichier.');
        $this->line(url($path));

        return self::SUCCESS;
    }
}
