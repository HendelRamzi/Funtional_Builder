<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Filament\Pages\Settings;
use App\Filament\Pages\Temporizadores;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\FunctionalDocuments\Application\RevisionReview;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AlarmDelaySettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_saved_delay_text_is_shared_by_the_form_preview_and_revision_review(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());
        Livewire::test(Settings::class)->assertSee('Temporizadores')->assertSee(Temporizadores::getUrl(), false);
        $template = 'déclenchement dans {delay} secondes.';

        Livewire::test(Temporizadores::class)->assertSet('data.delayTemplate', AlarmDelayText::DEFAULT_TEMPLATE)
            ->fillForm(['delayTemplate' => $template])->call('save')
            ->assertHasNoErrors()->assertNotified('Texte du délai enregistré');

        $this->assertDatabaseHas('application_settings', ['name' => 'rubrics.alarm_delay_text', 'value' => $template]);
        $this->actingAs(User::factory()->superAdmin()->create());
        Livewire::test(Temporizadores::class)->assertSet('data.delayTemplate', $template);
        $this->seed(DocumentBuilderDemoSeeder::class);
        Livewire::test(DocumentBuilderDemo::class)
            ->assertSee('AH – 100 %, déclenchement dans 20 secondes.')
            ->assertSee('AL – 15 %')
            ->assertDontSee('AL – 15 %, déclenchement');

        $reference = ['sections' => [['unit' => 'bar', 'alarms' => [['id' => 'alarm-1', 'code' => 'AH', 'value' => 5]]]]];
        $current = $reference;
        $current['sections'][0]['alarms'][0]['delay'] = 30;
        $changes = app(RevisionReview::class)->compare($current, $reference);
        $this->assertSame('AH – 5 bar', $changes[0]['before']);
        $this->assertSame('AH – 5 bar, déclenchement dans 30 secondes.', $changes[0]['after']);
    }

    public function test_condition_template_is_validated_and_renders_after_the_delay(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());
        Livewire::test(Temporizadores::class)->set('data.conditionTemplate', 'Condition sans variable')
            ->call('save')->assertHasErrors(['data.conditionTemplate' => 'regex'])
            ->set('data.delayTemplate', 'Activé après {delay} s.')
            ->set('data.conditionTemplate', 'Conditionné par {condition}.')
            ->call('save')->assertHasNoErrors();

        $setting = app(AlarmDelayText::class);
        $suffix = $setting->suffix(5, 'Pompe en marche');
        $this->assertSame(', Activé après 5 s. Conditionné par Pompe en marche.', $suffix);
        $this->assertSame(['Alarme', 5.0, 'Pompe en marche'], $setting->splitSuffix('Alarme'.$suffix));
    }

    public function test_the_delay_template_must_include_the_duration_placeholder(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());

        Livewire::test(Temporizadores::class)
            ->fillForm(['delayTemplate' => 'Sans variable'])->call('save')
            ->assertHasErrors(['data.delayTemplate' => 'regex']);

        $this->assertDatabaseCount('application_settings', 0);
    }

    public function test_a_user_without_settings_access_cannot_open_temporizadores(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->projectManager()->create());

        $this->get(Temporizadores::getUrl())->assertForbidden();
    }
}
