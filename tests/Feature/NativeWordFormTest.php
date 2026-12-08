<?php

namespace Tests\Feature;

use App\Filament\Resources\Words\Pages\CreateWord;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NativeWordFormTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** La ressource existante doit rester ouvrable avec le champ réellement stockable. */
    public function test_word_creation_uses_the_native_definition_field(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(CreateWord::class)
            ->assertSuccessful()
            ->assertFormFieldExists('definition')
            ->assertFormFieldDoesNotExist('content')
            ->fillForm(['definition' => 'Fonctionnel de démonstration'])
            ->assertFormSet(['definition' => 'Fonctionnel de démonstration']);
    }
}
