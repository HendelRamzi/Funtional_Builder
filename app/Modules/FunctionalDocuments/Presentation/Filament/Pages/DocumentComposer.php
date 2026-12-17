<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Concerns\ComposesDocument;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Démonstration conservée : aucune écriture documentaire. */
class DocumentComposer extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('prototype.access') ?? false;
    }

    use ComposesDocument;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected string $view = 'filament.pages.document-composer';

    protected Width|string|null $maxContentWidth = Width::Full;

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('Test Builder / Repeater');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Construction du document — test connecté');
    }
}
