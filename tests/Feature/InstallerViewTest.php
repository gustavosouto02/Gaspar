<?php

namespace Tests\Feature;

use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class InstallerViewTest extends TestCase
{
    public function test_formulario_nao_assume_um_provedor(): void
    {
        $this->view('instalar', ['errors' => new ViewErrorBag])
            ->assertSee('name="mail_from_address"', false)
            ->assertSeeInOrder(['value="auto"', 'selected', 'value="ssl"'], false)
            ->assertDontSee('value="smtp.titan.email"', false);
    }
}
