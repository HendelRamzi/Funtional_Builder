<?php

namespace Tests\Feature;

use App\Filament\Pages\LanguageSettings;
use App\Filament\Pages\Settings;
use App\Filament\Pages\Temporizadores;
use App\Models\User;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InterfaceLocaleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_user_can_choose_a_language_from_settings_and_use_it_in_livewire(): void
    {
        $user = User::factory()->engineer()->create();
        $this->actingAs($user);

        $settings = Settings::getUrl(panel: 'admin');
        $language = LanguageSettings::getUrl(panel: 'admin');
        $update = route('filament.admin.preferences.language');

        $this->get($settings)->assertOk()->assertSee($language)->assertSee('Langue de l’interface');
        $this->get($language)->assertOk()
            ->assertSee('Français')->assertSee('English')->assertSee('Español')->assertSee('Català')
            ->assertSee('lang="fr"', false);

        foreach ([
            'en' => 'Interface language',
            'es' => 'Idioma de la interfaz',
            'ca' => 'Llengua de la interfície',
            'fr' => 'Langue de l’interface',
        ] as $locale => $title) {
            $this->from($language)->post($update, ['locale' => $locale])->assertRedirect($language);
            $this->assertSame($locale, $user->fresh()->preferredLocale());
            $this->get($language)->assertOk()->assertSee($title)->assertSee('lang="'.$locale.'"', false);
        }

        $this->from($language)->post($update, ['locale' => 'ca'])->assertRedirect($language);
        $this->actingAs($user->fresh());
        $this->get(DocumentRevisionResource::getUrl(panel: 'admin'))->assertOk()->assertSee('Importa una revisió');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app()->setLocale($user->fresh()->preferredLocale());
        Livewire::test(ListDocumentRevisions::class)
            ->assertSee('Importa una revisió')
            ->set('activeTab', 'current')
            ->assertSee('Versions vigents');
    }

    public function test_the_language_route_validates_input_and_catalogue_settings_keep_their_permissions(): void
    {
        $manager = User::factory()->projectManager()->create();
        $update = route('filament.admin.preferences.language');
        $this->post($update, ['locale' => 'es'])->assertRedirect('/admin/login');

        $this->actingAs($manager);
        $this->get(Settings::getUrl(panel: 'admin'))->assertOk()
            ->assertSee(LanguageSettings::getUrl(panel: 'admin'))
            ->assertDontSee(Temporizadores::getUrl(panel: 'admin'));
        $this->get(Temporizadores::getUrl(panel: 'admin'))->assertForbidden();
        $this->post($update, ['locale' => 'de'])->assertSessionHasErrors('locale');
        $this->assertSame('fr', $manager->fresh()->preferredLocale());
    }
}
