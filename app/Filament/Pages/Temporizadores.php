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

class Temporizadores extends Page
{
    protected static ?string $title = 'Temporizadores';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.temporizadores';

    public array $data = [];

    public static function canAccess(): bool
    {
        return Settings::canAccess();
    }

    public function mount(AlarmDelayText $setting): void
    {
        $this->form->fill(['delayTemplate' => $setting->template()]);
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [Settings::getUrl() => 'Retour aux paramètres'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Délai')
                ->description('Ce texte s’affiche lorsqu’un retard d’activation est renseigné dans une liste d’alarmes.')
                ->schema([
                    TextInput::make('delayTemplate')
                        ->label('Texte du délai')
                        ->helperText('Placez {delay} à l’endroit où la durée en secondes doit apparaître.')
                        ->required()
                        ->trim()
                        ->maxLength(255)
                        ->rule('regex:/'.preg_quote(AlarmDelayText::TOKEN, '/').'/')
                        ->validationMessages(['regex' => 'Le texte doit contenir le repère {delay}.']),
                ]),
        ]);
    }

    #[Exposed]
    public function save(AlarmDelayText $setting): void
    {
        abort_unless(static::canAccess(), 403);

        $setting->save($this->form->getState()['delayTemplate']);

        Notification::make()->title('Texte du délai enregistré')->success()->send();
    }
}
