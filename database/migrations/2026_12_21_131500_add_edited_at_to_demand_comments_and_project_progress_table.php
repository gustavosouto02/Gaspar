<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demand_comments', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('is_internal');
        });

        Schema::table('project_progress', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('demand_comments', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });

        Schema::table('project_progress', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
