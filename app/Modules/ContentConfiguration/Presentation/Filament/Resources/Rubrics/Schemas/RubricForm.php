<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Schemas;

use App\Modules\ContentConfiguration\Domain\BlockRegistry;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/** Compose une définition de formulaire, jamais le contenu d'un équipement. */
class RubricForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(['lg' => 3])->components([
            Group::make()->schema(self::fields())->columns(2)->columnSpan(['lg' => 2]),
            Section::make('Aperçu')->description('Données d’exemple pour chaque groupe.')
                ->schema([
                    View::make('content-configuration::rubric-definition-preview')->viewData(fn (Get $get): array => [
                        'label' => $get('label'),
                        'groups' => $get('definition.groups') ?? [],
                    ]),
                ])->columnSpan(['lg' => 1]),
        ]);
    }

    /** Le même schéma et le même aperçu servent à la création et à la modification. */
    private static function fields(): array
    {
        return [
            TextInput::make('label')->label('Titre de la rubrique')->required()->maxLength(255)
                ->live(debounce: 400),

            Section::make('Sections concernées')
                ->collapsible()
                ->description('Définissez les sections d’équipements qui pourront utiliser cette rubrique.')
                ->schema([
                    // Le choix reste explicite et accessible, sans menu déroulant.
                    Radio::make('section_scope')->label('À quelles sections s’applique cette rubrique ?')->options([
                        'all' => 'Toutes les sections',
                        'restricted' => 'Certaines sections',
                    ])->descriptions([
                        'all' => 'Disponible pour toutes les sections d’équipements.',
                        'restricted' => 'Disponible uniquement pour les sections choisies ci-dessous.',
                    ])->columns(1)
                        ->default('all')->required()->live()->in(['all', 'restricted']),
                    CheckboxList::make('sections')->label('Choisissez les sections autorisées')
                        ->options(DocumentSectionType::withTrashed()->orderBy('id')->pluck('label', 'code')->all())
                        ->columns(['default' => 1, 'sm' => 2])->columnSpanFull()
                        ->visible(fn (Get $get): bool => $get('section_scope') === 'restricted')
                        ->required(fn (Get $get): bool => $get('section_scope') === 'restricted'),
                ])->columnSpanFull(),

            Section::make('Structure et contenu')
                ->description('Organisez les groupes de la rubrique, choisissez leur format et ajoutez un sous-titre si nécessaire. L’aperçu à droite reflète vos choix.')
                ->schema([
                    Builder::make('definition.groups')->label('Structure de la rubrique')
                        // La création commence avec un groupe ; les définitions existantes sont réhydratées.
                        ->default(fn (): array => [['type' => 'group', 'data' => [
                            'key' => 'group_'.Str::uuid()->getHex(), 'required' => true,
                            'max_depth' => 2, 'max_text_length' => 2000, 'item_format' => 'text',
                        ]]])
                        ->deletable(fn (Builder $component): bool => count($component->getRawState() ?? []) > 1)
                        ->blocks([
                            Block::make('group')->label('Groupe de contenu')->schema([
                                // Une identité stable est conservée sans demander de saisie technique.
                                Hidden::make('key')->default(fn (): string => 'group_'.Str::uuid()->getHex())
                                    ->required()->rules(['string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/']),
                                TextInput::make('label')->label('Sous-titre facultatif')->maxLength(255)
                                    ->live(debounce: 400)
                                    ->helperText('Laisser vide pour afficher directement le contenu sous le titre de la rubrique.'),
                                Select::make('block_type')->label('Format du groupe')->required()
                                    ->options(app(BlockRegistry::class)->options())->live()->columnSpanFull(),
                                Select::make('item_format')->label('Format de saisie des éléments')
                                    ->options(['text' => 'Texte libre', 'alarms' => 'Alarmas', 'parameters' => 'Parámetros', 'timers' => 'Timers'])
                                    ->default('text')->required()->live()
                                    ->visible(fn (Get $get): bool => $get('block_type') === 'bullet_list'),
                                Toggle::make('required')->label('Contenu obligatoire')->default(true)->live()
                                    ->helperText('Activé : la liste doit contenir au moins un élément. Désactivé : une liste vide et son sous-titre ne sont pas affichés.'),
                                TextInput::make('max_depth')->label('Profondeur maximale')->integer()
                                    ->minValue(1)->maxValue(BlockRegistry::MAX_LIST_DEPTH)->default(2)->required()->live(debounce: 400)
                                    ->visible(fn (Get $get): bool => $get('block_type') === 'nested_list'),
                                TextInput::make('max_text_length')->label('Longueur maximale du texte')->integer()
                                    ->minValue(1)->maxValue(10000)->default(2000)->required(),
                            ])->columns(2),
                        ])
                        ->minItems(1)->required()->blockNumbers(false)->collapsible()->live()
                        ->addActionLabel('Ajouter un groupe')->columnSpanFull(),
                ])->columnSpanFull()->collapsible(),
        ];
    }

    /** Retire uniquement l'enveloppe UI du Builder avant la validation métier. */
    public static function configurationData(array $data): array
    {
        $data['definition']['groups'] = array_map(
            function (array $group): array {
                $data = $group['data'];
                // Le sélecteur est simple ; le contrat de stockage conserve une liste d'un élément.
                $data['allowed_blocks'] = [$data['block_type']];
                unset($data['block_type']);

                return $data;
            },
            array_values($data['definition']['groups']),
        );

        return $data;
    }
}
