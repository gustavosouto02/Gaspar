<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_permissions', function (Blueprint $table) {
            $table->boolean('is_reader')
                ->default(false)
                ->after('process_status_id');

            // Cria o novo índice único antes de remover o antigo (garante índice para a FK de entity_id no MySQL)
            $table->unique(
                ['entity_id', 'custom_field_id', 'process_status_id', 'is_reader', 'in_matrix'],
                'field_perms_entity_field_status_reader_unique'
            );
        });

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->dropUnique('field_perms_entity_field_status_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('field_permissions')->where('is_reader', true)->exists()) {
            throw new RuntimeException('Existem permissões de leitores. Reversão interrompida para preservar os dados.');
        }

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->unique(
                ['entity_id', 'custom_field_id', 'process_status_id', 'in_matrix'],
                'field_perms_entity_field_status_unique'
            );
        });

        Schema::table('field_permissions', function (Blueprint $table) {
            $table->dropUnique('field_perms_entity_field_status_reader_unique');
            $table->dropColumn('is_reader');
        });
    }
};
