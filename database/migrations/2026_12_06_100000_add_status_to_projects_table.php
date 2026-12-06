<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'status')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->string('status')->default('INITIATION')->after('is_active');
            });
        }

        // Aproveita a situação antiga (ProcessStatus) quando o nome equivale a uma nova.
        $map = [
            'iniciação' => 'INITIATION', 'iniciacao' => 'INITIATION',
            'planejamento' => 'PLANNING', 'em planejamento' => 'PLANNING',
            'execução' => 'EXECUTION', 'execucao' => 'EXECUTION', 'em execução' => 'EXECUTION',
            'encerramento' => 'CLOSING',
            'encerrado' => 'CLOSED', 'encerrada' => 'CLOSED', 'concluído' => 'CLOSED', 'concluída' => 'CLOSED', 'finalizado' => 'CLOSED',
            'suspenso' => 'SUSPENDED', 'suspensa' => 'SUSPENDED',
            'cancelado' => 'CANCELED', 'cancelada' => 'CANCELED',
        ];

        $statuses = DB::table('process_statuses')->pluck('name', 'id');
        foreach (DB::table('projects')->whereNotNull('process_status_id')->get(['id', 'process_status_id']) as $project) {
            $name = mb_strtolower(trim((string) ($statuses[$project->process_status_id] ?? '')));
            if (isset($map[$name])) {
                DB::table('projects')->where('id', $project->id)->update(['status' => $map[$name]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
