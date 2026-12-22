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

    public function test_teste_de_email_antes_de_instalar_mostra_a_resposta_do_servidor(): void
    {
        config(['app.installed_file_path' => storage_path('app/nao-instalado.txt')]);

        $this->postJson('/instalar/testar-email', [
            'mail_host' => '127.0.0.1',
            'mail_port' => 1,
            'mail_test_recipient' => 'a@x.com',
        ])->assertStatus(422)->assertJsonPath('ok', false)->assertSee('recusou o envio');
    }

    public function test_teste_de_email_fica_bloqueado_depois_de_instalado(): void
    {
        $lock = tempnam(sys_get_temp_dir(), 'installed');
        config(['app.installed_file_path' => $lock]);

        $response = $this->postJson('/instalar/testar-email', ['mail_host' => '127.0.0.1']);
        unlink($lock);

        $response->assertForbidden();
    }
}
