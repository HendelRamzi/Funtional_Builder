<?php

namespace Tests\Feature;

use App\Filament\Resources\Words\Pages\CreateWord;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class NativeWordFormTest extends TestCase
{
    /** La ressource existante doit rester ouvrable avec le champ réellement stockable. */
    public function test_word_creation_uses_the_native_definition_field(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->make(['id' => 1]));

        Livewire::test(CreateWord::class)
            ->assertSuccessful()
            ->assertFormFieldExists('definition')
            ->assertFormFieldDoesNotExist('content')
            ->fillForm(['definition' => 'Fonctionnel de démonstration'])
            ->assertFormSet(['definition' => 'Fonctionnel de démonstration']);
    }
}
