<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Ancienne table retiree apres reprise des donnees. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::drop('legacy_document_comment_messages');
    }

    public function down(): void
    {
        throw new RuntimeException('Restaurer la sauvegarde pour revenir au schema precedent.');
    }
};
