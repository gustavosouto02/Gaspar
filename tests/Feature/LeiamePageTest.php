<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\Leiame;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeiamePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_le_o_manual_em_admin_leiame(): void
    {
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]));

        $this->get('/admin/leiame')
            ->assertOk()
            ->assertSee('Manual de instalação, atualização e desinstalação', false)
            ->assertSee('Atualizar o Sistema', false);

        $this->get('/admin/leiame?documento=hostgator')->assertOk()->assertSee('Atualize pelo painel', false);
        // Documento desconhecido volta ao manual; nunca lê outro arquivo
        $this->get('/admin/leiame?documento=../../.env')->assertOk()->assertDontSee('APP_KEY', false);
    }

    public function test_quem_nao_e_administrador_nao_acessa(): void
    {
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]));

        $this->get('/admin/leiame')->assertForbidden();
        Livewire::test(Leiame::class)->assertForbidden();
    }

    public function test_visitante_vai_para_o_login(): void
    {
        $this->get('/admin/leiame')->assertRedirect();
    }
}
