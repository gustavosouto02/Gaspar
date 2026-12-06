<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_manager', function (Blueprint $table) {
            $table->uuid('project_id');
            $table->uuid('user_id');
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['project_id', 'user_id']);
        });

        // O antigo "Gerente" (texto com o nome do usuário) vira gestor do projeto, mas só se for
        // um usuário Gestor ativo: administrador não é gestor de projeto (ele edita todos).
        $users = DB::table('users')->whereNull('deleted_at')->where('user_role', 'GESTOR')->where('is_active', true)->pluck('id', 'name');
        foreach (DB::table('projects')->whereNotNull('manager_name')->get(['id', 'manager_name']) as $project) {
            if (isset($users[$project->manager_name])) {
                DB::table('project_manager')->insert([
                    'project_id' => $project->id,
                    'user_id' => $users[$project->manager_name],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_manager');
    }
};
