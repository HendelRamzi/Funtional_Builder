<?php

namespace App\Filament\Pages;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;

class Temporizadores extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.temporizadores';

    public array $data = [];

    public static function canAccess(): bool
    {
        return Settings::canManageCatalogue();
    }

    public function mount(AlarmDelayText $setting): void
    {
        $this->form->fill(['delayTemplate' => $setting->template()]);
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [Settings::getUrl() => __('Retour aux paramètres')];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Délai')
                ->description(__('Ce texte s’affiche lorsqu’un retard d’activation est renseigné dans une liste d’alarmes.'))
                ->schema([
                    TextInput::make('delayTemplate')
                        ->label(__('Texte du délai'))
                        ->helperText(__('Placez {delay} à l’endroit où la durée en secondes doit apparaître.'))
                        ->required()
                        ->trim()
                        ->maxLength(255)
                        ->rule('regex:/'.preg_quote(AlarmDelayText::TOKEN, '/').'/')
                        ->validationMessages(['regex' => __('Le texte doit contenir le repère {delay}.')]),
                ]),
        ]);
    }

    #[Exposed]
    public function save(AlarmDelayText $setting): void
    {
        abort_unless(static::canAccess(), 403);

        $setting->save($this->form->getState()['delayTemplate']);

        Notification::make()->title(__('Texte du délai enregistré'))->success()->send();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Temporizadores');
    }
}
