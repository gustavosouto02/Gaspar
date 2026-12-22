<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\MyDemands;
use App\Filament\Pages\SetPassword;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Models\User;
use App\Notifications\UserAccessNotification;
use App\Support\InitialAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class InitialAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);
    }

    public function test_senha_gerada_atende_ao_criterio_e_varia(): void
    {
        $senhas = collect(range(1, 30))->map(fn () => InitialAccess::generatePassword());

        foreach ($senhas as $senha) {
            $this->assertSame(10, strlen($senha));
            $this->assertTrue(Validator::make(['p' => $senha], ['p' => InitialAccess::rule()])->passes());
        }

        $this->assertGreaterThan(25, $senhas->unique()->count());
    }

    public function test_cadastro_gera_senha_provisoria_e_exige_troca(): void
    {
        $this->actingAs($this->admin());

        $page = Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Maria Souza', 'email' => 'maria@x.com', 'phone' => '(61) 98888-0000', 'user_role' => UserRoleEnum::VIEWER->value])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'maria@x.com')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertNotEmpty($user->password);

        $senha = session('initial_access_password');
        $this->assertTrue(Hash::check($senha, $user->password));
        $page->assertRedirect(ViewUser::getUrl(['record' => $user]));
    }

    public function test_tela_do_usuario_abre_a_mensagem_e_envia_por_email(): void
    {
        Notification::fake();
        $this->actingAs($this->admin());
        $user = User::factory()->create(['name' => 'Maria Souza']);

        Livewire::test(ViewUser::class, ['record' => $user->getRouteKey()])
            ->callAction('resetPassword')
            ->assertSee('Senha provisória')
            ->callMountedAction()
            ->assertNotified();

        Notification::assertSentTo($user, UserAccessNotification::class);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_usuario_com_senha_provisoria_e_levado_a_definir_a_senha(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)->get('/admin')->assertRedirect(SetPassword::getUrl());
        $this->actingAs($user)->get(SetPassword::getUrl())->assertOk();
    }

    public function test_usuario_normal_nao_e_redirecionado(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(SetPassword::getUrl())->assertRedirect(MyDemands::getUrl());
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_definir_senha_libera_o_acesso(): void
    {
        $user = User::factory()->create(['must_change_password' => true, 'password' => 'Provisoria1']);
        $this->actingAs($user);

        Livewire::test(SetPassword::class)
            ->fillForm(['password' => 'fraca', 'passwordConfirmation' => 'fraca'])
            ->call('save')
            ->assertHasFormErrors(['password']);

        Livewire::test(SetPassword::class)
            ->fillForm(['password' => 'Provisoria1', 'passwordConfirmation' => 'Provisoria1'])
            ->call('save')
            ->assertHasErrors('data.password');

        Livewire::test(SetPassword::class)
            ->fillForm(['password' => 'NovaSenha42', 'passwordConfirmation' => 'NovaSenha42'])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('NovaSenha42', $user->password));
    }
}
