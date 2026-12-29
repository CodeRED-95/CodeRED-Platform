<?php

namespace Tests\Feature\Public;

use Tests\TestCase;

class RecordatoriosShalomLegalPagesTest extends TestCase
{
    public function test_privacy_page_is_public_and_covers_what_the_extension_handles(): void
    {
        $this->get('/privacy/recordatorios-de-shalom')
            ->assertOk()
            ->assertSee('"Recordatorios de Shalom"', false)
            ->assertSeeInOrder(['Clave del paquete', 'Número de orden', 'documento del destinatario', 'Fecha y hora', 'Correo y contraseña', 'dirección IP'])
            ->assertSee('uso limitado')
            ->assertSee(config('codered.support_email'))
            ->assertSee(config('codered.recordatorios_shalom_privacy_updated_at'))
            ->assertSee(route('public.recordatorios-de-shalom.support'));
    }

    public function test_support_page_is_public(): void
    {
        $this->get('/support/recordatorios-de-shalom')
            ->assertOk()
            ->assertSee(config('codered.support_email'))
            ->assertSee(route('public.recordatorios-de-shalom.privacy'));
    }

    /** El popup enlaza a la política: si la ruta cambia, Chrome puede rechazar la extensión. */
    public function test_extension_links_to_the_privacy_page(): void
    {
        $popup = (string) file_get_contents(base_path('packages/shalom-claves-extension/popup.html'));

        $this->assertStringContainsString('https://platform.codered.lat'.route('public.recordatorios-de-shalom.privacy', absolute: false), $popup);
    }
}
