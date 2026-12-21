<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remove regras específicas por papel (a matriz passa a ser apenas Campo x Situação)
        DB::table('field_permissions')
            ->whereNotNull('process_role_id')
            ->delete();

        // Deduplica eventuais linhas genéricas repetidas (no MySQL, UNIQUE permite múltiplos NULL)
        $seen = [];
        $duplicateIds = [];

        $rows = DB::table('field_permissions')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['id', 'entity_id', 'custom_field_id', 'process_status_id']);

        foreach ($rows as $row) {
            $key = "{$row->entity_id}|{$row->custom_field_id}|{$row->process_status_id}";
            if (isset($seen[$key])) {
                $duplicateIds[] = $row->id;
            } else {
                $seen[$key] = true;
            }
        }

        if (! empty($duplicateIds)) {
            DB::table('field_permissions')->whereIn('id', $duplicateIds)->delete();
        }

        // Cria o novo índice único antes de remover o antigo (garante índice para a FK de entity_id no MySQL)
        Schema::table('field_permissions', function (Blueprint $table) {
            $table->unique(
                ['entity_id', 'custom_field_id', 'process_status_id'],
                'field_perms_entity_field_status_unique'
            );
        });

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->dropForeign(['process_role_id']);
            $table->dropUnique('field_perms_unique');
            $table->dropColumn('process_role_id');
        });
    }

    public function down(): void
    {
        Schema::table('field_permissions', function (Blueprint $table) {
            $table->foreignUuid('process_role_id')
                ->nullable()
                ->after('process_status_id')
                ->constrained('process_roles')
                ->onDelete('cascade');

            $table->unique(
                ['entity_id', 'custom_field_id', 'process_status_id', 'process_role_id'],
                'field_perms_unique'
            );
        });

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->dropUnique('field_perms_entity_field_status_unique');
        });
    }
};
