<x-filament-panels::page class="test-builder-page">
    @include('filament.pages.test-builder.styles')
    @include('filament.pages.partials.rubric-revision-styles')

    <div class="tb-workbench"
        x-data="{{ view('filament.pages.test-builder.workspace-state')->render() }}"
        :data-mode="mode"
        :data-equipment-selected="Boolean(equipment)"
        :data-editing-equipment="String(editingEquipment)"
        data-comments-open="{{ $this->commentTarget ? 'true' : 'false' }}"
        data-exhausted-rubrics="{{ __('Toutes les rubriques disponibles sont déjà ajoutées.') }}"
        data-added="{{ __('Ajoutée') }}"
        data-modified="{{ __('Modifiée') }}"
        data-deleted="{{ __('Supprimée') }}"
        x-on:form-validation-error.window="showValidationErrors()"
    >
        @include('filament.pages.test-builder.header')

        <aside class="tb-outline tb-card" aria-label="{{ __('Sommaire du document') }}">
            @include('filament.pages.test-builder.navigation', ['navigationId' => 'desktop'])
        </aside>

        <header class="tb-editor-heading tb-card" :data-equipment-status="mode === 'focused' ? (equipment?.deleted ? 'deleted' : (equipment?.added ? 'added' : null)) : null" x-ref="editorHeading" tabindex="-1">
            <div>
                <div class="tb-equipment-title">
                    <h2 id="test-builder-structure" x-text="mode === 'document' ? @js(__('Structure du document')) : equipment ? (equipment.tag || @js(__('Nouvel équipement'))) : (section?.label || @js(__('Structure du document')))">{{ __('Structure du document') }}</h2>
                    <span x-cloak x-show="mode === 'focused' && equipment?.added">
                        <x-filament::badge color="success" size="sm">{{ __('Ajouté') }}</x-filament::badge>
                    </span>
                    <span x-cloak x-show="mode === 'focused' && equipment?.deleted">
                        <x-filament::badge color="danger" size="sm">{{ __('Supprimé') }}</x-filament::badge>
                    </span>
                </div>
                <p x-cloak x-show="mode === 'focused' && equipment?.description" x-text="equipment?.description"></p>
            </div>

            <div class="tb-equipment-navigation" x-cloak x-show="mode === 'focused' && equipment">
                <button type="button" class="tb-icon-button" aria-label="{{ __('Modifier le tag et la description') }}"
                    title="{{ __('Modifier le tag et la description') }}" :aria-pressed="editingEquipment"
                    :disabled="equipment?.deleted" x-on:click="editEquipment()">
                    <x-filament::icon icon="heroicon-o-pencil-square" />
                </button>
                <button type="button" class="tb-icon-button tb-step" aria-label="{{ __('Équipement précédent') }}"
                    :disabled="!adjacentEquipment(-1)" x-on:click="stepEquipment(-1)">
                    <x-filament::icon icon="heroicon-o-arrow-left" />
                </button>
                <button type="button" class="tb-icon-button tb-step" aria-label="{{ __('Équipement suivant') }}"
                    :disabled="!adjacentEquipment(1)" x-on:click="stepEquipment(1)">
                    <x-filament::icon icon="heroicon-o-arrow-right" />
                </button>
            </div>
        </header>

        <section class="tb-editor tb-card" aria-labelledby="test-builder-structure" :data-equipment-status="mode === 'focused' && equipment?.deleted ? 'deleted' : null">
            <div class="tb-rubric-bar" x-cloak x-show="mode === 'focused' && equipment">
                <div class="tb-rubric-tabs" role="group" aria-label="{{ __('Rubriques de l’équipement') }}">
                    <template x-for="rubric in equipment?.rubrics || []" :key="rubric.key">
                        <button type="button" :aria-pressed="rubricKey === rubric.key" x-on:click="selectRubric(rubric.key)">
                            <span x-text="rubric.label"></span>
                            <span class="tb-rubric-change" :data-revision="rubric.change" x-show="rubric.changeLabel" :title="rubric.changeLabel">
                                <span class="fi-sr-only" x-text="rubric.changeLabel"></span>
                            </span>
                        </button>
                    </template>
                </div>
            </div>

            <p class="tb-empty" role="status" x-cloak x-show="mode === 'document' && query.trim() && !filteredSections.length">{{ __('Aucun équipement ne correspond à cette recherche.') }}</p>

            <form id="test-builder-form" class="tb-form" x-ref="structure" wire:submit="validateDocument" novalidate>
                {{ $this->form }}
            </form>
        </section>

        @if ($this->commentTarget)
            @include('filament.pages.test-builder.comments')
        @endif

        <x-filament::modal id="document-index-mobile" slide-over width="sm" heading="{{ __('Sommaire') }}">
            @include('filament.pages.test-builder.navigation', ['navigationId' => 'mobile'])
        </x-filament::modal>
    </div>
</x-filament-panels::page>
