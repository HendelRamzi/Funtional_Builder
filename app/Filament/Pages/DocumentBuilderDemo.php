<?php

namespace App\Filament\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Pages\DocumentComposer;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class DocumentBuilderDemo extends DocumentComposer
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.test-builder.index';

    protected function showPrototypeComments(array $target): void
    {
        $this->commentTarget = $target;
        $this->cancelCommentEdit();
        $this->forceRender();
    }

    public function closeComments(): void
    {
        $this->commentTarget = null;
        $this->cancelCommentEdit();
    }

    protected function prototypeCommentAction(): Action
    {
        return parent::prototypeCommentAction()->button()->outlined()->color('gray');
    }

    public function commentForm(Schema $schema): Schema
    {
        return $schema->statePath('commentDraft')->components([
            Textarea::make('body')
                ->label(__('Message'))->hiddenLabel()->placeholder(__('Écrire un commentaire…'))
                ->required()->maxLength(3000)->rows(3),
        ]);
    }

    protected function rubricPreviewView(): string
    {
        return 'filament.pages.test-builder.rubric-preview';
    }

    protected function exampleListItems(array $group): array
    {
        $items = parent::exampleListItems($group);

        if ($group['key'] === 'abrir' && $group['allowed_blocks'][0] === 'nested_list') {
            $items[] = [
                'text' => 'Orden de apertura recibida',
                'show_bullet' => true,
                'children' => ($group['max_depth'] ?? 1) >= 2 ? [
                    ['text' => 'Orden desde el panel local', 'show_bullet' => true],
                    ['text' => 'Orden desde el sistema de control', 'show_bullet' => true],
                ] : [],
            ];
        }

        if ($group['key'] === 'cerrar' && $group['allowed_blocks'][0] === 'nested_list') {
            $items[] = ['text' => 'Parada de emergencia', 'show_bullet' => true];
            $items[] = ['text' => 'Fallo de comunicación', 'show_bullet' => true];
        }

        return $items;
    }

    protected function getHeaderActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->color('gray')->outlined()->icon(Heroicon::ArrowPath),
            parent::getHeaderActions(),
        );
    }
}
