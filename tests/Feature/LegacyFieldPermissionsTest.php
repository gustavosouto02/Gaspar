<?php

namespace Tests\Feature;

use App\Enums\FieldPermissionEnum;
use App\Models\CustomEntity;
use App\Models\CustomField;
use App\Models\FieldPermission;
use App\Models\ProcessRole;
use App\Models\ProcessStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegacyFieldPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_all_values_and_only_exposes_latest_generic_rule(): void
    {
        // Recria o esquema anterior na base efêmera de testes.
        $matrix = require database_path('migrations/2026_12_21_150000_preserve_legacy_field_permissions.php');
        if (Schema::hasColumn('field_permissions', 'is_reader')) {
            $readers = require database_path('migrations/2026_12_21_190000_add_is_reader_to_field_permissions_table.php');
            $readers->down();
        }
        $matrix->down();
        $cell = [
            'entity_id' => CustomEntity::factory()->create()->id,
            'custom_field_id' => CustomField::factory()->create()->id,
            'process_status_id' => ProcessStatus::factory()->create()->id,
        ];
        $rows = [];
        foreach ([null, null, ProcessRole::factory()->create()->id] as $i => $role) {
            $rows[] = $cell + [
                'id' => (string) Str::uuid7(),
                'process_role_id' => $role,
                'permission' => ($i === 1 ? FieldPermissionEnum::OPTIONAL : FieldPermissionEnum::HIDDEN)->value,
                'updated_at' => '2026-01-0'.($i + 1).' 12:00:00',
            ];
        }
        DB::table('field_permissions')->insert($rows);
        $matrix->up();
        if (isset($readers)) {
            $readers->up();
        }
        foreach ($rows as $row) {
            $this->assertDatabaseHas('field_permissions', $row);
        }
        $this->assertSame([$rows[1]['id']], FieldPermission::where($cell)->pluck('id')->all());
    }
}
