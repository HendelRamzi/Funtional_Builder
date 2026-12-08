<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Concerns\ComposesDocument;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/** Démonstration conservée : aucune écriture documentaire. */
class DocumentComposer extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('prototype.access') ?? false;
    }

    use ComposesDocument;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Test Builder / Repeater';

    protected static ?string $title = 'Construction du document — test connecté';

    protected string $view = 'filament.pages.document-composer';

    protected Width|string|null $maxContentWidth = Width::Full;
}
