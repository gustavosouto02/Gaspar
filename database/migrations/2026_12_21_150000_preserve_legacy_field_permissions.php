<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NULL mantém a regra antiga fora da matriz e permite várias linhas históricas.
        Schema::table('field_permissions', function (Blueprint $table) {
            $table->boolean('in_matrix')->nullable()->default(true);
        });

        DB::table('field_permissions')->whereNotNull('process_role_id')->update(['in_matrix' => null]);

        // Só a regra genérica mais recente de cada célula fica ativa.
        $rows = DB::table('field_permissions')->whereNull('process_role_id')
            ->orderBy('entity_id')->orderBy('custom_field_id')->orderBy('process_status_id')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->select(['id', 'entity_id', 'custom_field_id', 'process_status_id']);

        $previous = null;
        foreach ($rows->lazy(1000) as $row) {
            $key = [$row->entity_id, $row->custom_field_id, $row->process_status_id];
            if ($key === $previous) {
                DB::table('field_permissions')->where('id', $row->id)->update(['in_matrix' => null]);
            }
            $previous = $key;
        }

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->unique(
                ['entity_id', 'custom_field_id', 'process_status_id', 'in_matrix'],
                'field_perms_entity_field_status_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('field_permissions', function (Blueprint $table) {
            $table->dropUnique('field_perms_entity_field_status_unique');
            $table->dropColumn('in_matrix');
        });
    }
};
