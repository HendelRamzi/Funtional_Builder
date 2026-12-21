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
            Section::make('Aperçu')->description(__('Données d’exemple pour chaque groupe.'))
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
            TextInput::make('label')->label(__('Titre de la rubrique'))->required()->maxLength(255)
                ->live(debounce: 400),

            Section::make('Sections concernées')
                ->collapsible()
                ->description(__('Définissez les sections d’équipements qui pourront utiliser cette rubrique.'))
                ->schema([
                    // Le choix reste explicite et accessible, sans menu déroulant.
                    Radio::make('section_scope')->label(__('À quelles sections s’applique cette rubrique ?'))->options([
                        'all' => __('Toutes les sections'),
                        'restricted' => __('Certaines sections'),
                    ])->descriptions([
                        'all' => __('Disponible pour toutes les sections d’équipements.'),
                        'restricted' => __('Disponible uniquement pour les sections choisies ci-dessous.'),
                    ])->columns(1)
                        ->default('all')->required()->live()->in(['all', 'restricted']),
                    CheckboxList::make('sections')->label(__('Choisissez les sections autorisées'))
                        ->options(DocumentSectionType::withTrashed()->inCatalogueOrder()->pluck('label', 'code')->all())
                        ->columns(['default' => 1, 'sm' => 2])->columnSpanFull()
                        ->visible(fn (Get $get): bool => $get('section_scope') === 'restricted')
                        ->required(fn (Get $get): bool => $get('section_scope') === 'restricted'),
                ])->columnSpanFull(),

            Section::make('Structure et contenu')
                ->description(__('Organisez les groupes de la rubrique, choisissez leur format et ajoutez un sous-titre si nécessaire. L’aperçu à droite reflète vos choix.'))
                ->schema([
                    Builder::make('definition.groups')->label(__('Structure de la rubrique'))
                        // La création commence avec un groupe ; les définitions existantes sont réhydratées.
                        ->default(fn (): array => [['type' => 'group', 'data' => [
                            'key' => 'group_'.Str::uuid()->getHex(), 'required' => true,
                            'max_depth' => 2, 'max_text_length' => 2000, 'item_format' => 'text',
                        ]]])
                        ->deletable(fn (Builder $component): bool => count($component->getRawState() ?? []) > 1)
                        ->blocks([
                            Block::make('group')->label(__('Groupe de contenu'))->schema([
                                // Une identité stable est conservée sans demander de saisie technique.
                                Hidden::make('key')->default(fn (): string => 'group_'.Str::uuid()->getHex())
                                    ->required()->rules(['string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/']),
                                TextInput::make('label')->label(__('Sous-titre facultatif'))->maxLength(255)
                                    ->live(debounce: 400)
                                    ->helperText(__('Laisser vide pour afficher directement le contenu sous le titre de la rubrique.')),
                                Select::make('block_type')->label(__('Format du groupe'))->required()
                                    ->options(app(BlockRegistry::class)->options())->live()->columnSpanFull(),
                                Select::make('item_format')->label(__('Format de saisie des éléments'))
                                    ->options(['text' => __('Texte libre'), 'alarms' => __('Alarmas'), 'parameters' => __('Parámetros'), 'timers' => __('Timers')])
                                    ->default('text')->required()->live()
                                    ->visible(fn (Get $get): bool => $get('block_type') === 'bullet_list'),
                                Toggle::make('optional')->label(__('Sous-titre optionnel'))->default(false)->live()
                                    ->helperText(__('Le groupe est proposé dans la modale. Son contenu devient obligatoire dès qu’il est ajouté.')),
                                Toggle::make('required')->label(__('Contenu obligatoire'))->default(true)->live()
                                    ->hidden(fn (Get $get): bool => (bool) $get('optional'))
                                    ->helperText(__('Activé : la liste doit contenir au moins un élément. Désactivé : une liste vide et son sous-titre ne sont pas affichés.')),
                                TextInput::make('max_depth')->label(__('Profondeur maximale'))->integer()
                                    ->minValue(1)->maxValue(BlockRegistry::MAX_LIST_DEPTH)->default(2)->required()->live(debounce: 400)
                                    ->visible(fn (Get $get): bool => $get('block_type') === 'nested_list'),
                                TextInput::make('max_text_length')->label(__('Longueur maximale du texte'))->integer()
                                    ->minValue(1)->maxValue(10000)->default(2000)->required(),
                            ])->columns(2),
                        ])
                        ->minItems(1)->required()->blockNumbers(false)->collapsible()->live()
                        ->addActionLabel(__('Ajouter un groupe'))->columnSpanFull(),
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
