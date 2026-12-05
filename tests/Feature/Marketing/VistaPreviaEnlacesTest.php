<?php

namespace Tests\Feature\Marketing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VistaPreviaEnlacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_portada_trae_la_vista_previa_para_compartir_el_enlace(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('images/vista-previa.jpg').'?v=1">', false)
            ->assertSee('<meta property="og:title" content="Atlantia Store">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

        $this->assertFileExists(public_path('images/vista-previa.jpg'));
    }

    public function test_cada_pagina_comparte_su_propio_titulo_y_direccion(): void
    {
        $this->get(route('vende'))
            ->assertOk()
            ->assertSee('<meta property="og:title" content="Vende en Atlantia | Atlantia Store">', false)
            ->assertSee('<meta property="og:url" content="'.route('vende').'">', false);
    }
}
