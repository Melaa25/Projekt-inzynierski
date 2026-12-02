<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\User;
use App\Models\WarehouseLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_and_manager_cannot_export_or_import_database(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_WORKER]));
        $this->getJson('/api/backup/export')->assertForbidden();
        $this->postJson('/api/backup/import', [])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_MANAGER]));
        $this->getJson('/api/backup/export')->assertForbidden();
        $this->postJson('/api/backup/import', [])->assertForbidden();
    }

    public function test_exported_backup_can_be_imported_back_with_the_same_ids(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);

        $zone = WarehouseLocation::create(['code' => 'S1', 'name' => 'Strefa 1', 'type' => 'strefa']);
        $shelf = WarehouseLocation::create(['code' => 'S1-P1', 'name' => 'Półka 1', 'type' => 'polka', 'parent_id' => $zone->id]);
        $material = Material::create(['name' => 'Blacha DC01', 'weight' => 25.5, 'length' => 2000, 'thickness' => 2]);

        $this->postJson('/api/batches/receive-material', [
            'material_id' => $material->id,
            'quantity' => 10,
            'location_id' => $shelf->id,
        ])->assertSuccessful();

        $backup = $this->getJson('/api/backup/export')
            ->assertOk()
            ->assertJsonPath('format', 'wms-backup')
            ->assertJsonCount(1, 'tables.users')
            ->assertJsonCount(2, 'tables.warehouse_locations')
            ->assertJsonCount(1, 'tables.material_batches')
            ->assertJsonCount(1, 'tables.material_movements')
            ->json();

        // Dane w nowej bazie, ktore maja zostac zastapione kopia.
        Material::create(['name' => 'Material do usuniecia', 'weight' => 1, 'length' => 1, 'thickness' => 1]);

        $this->postJson('/api/backup/import', $backup)
            ->assertOk()
            ->assertJsonPath('counts.material_batches', 1);

        $this->assertDatabaseMissing('materials', ['name' => 'Material do usuniecia']);
        $this->assertDatabaseHas('materials', ['id' => $material->id, 'name' => 'Blacha DC01']);
        $this->assertDatabaseHas('warehouse_locations', ['id' => $shelf->id, 'parent_id' => $zone->id]);
        $this->assertDatabaseHas('material_batches', ['batch_code' => 'BL-0001', 'quantity' => 10]);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'password' => $admin->password]);

        // Stare tokeny sa usuwane, wiec po imporcie trzeba sie zalogowac od nowa.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_import_is_rejected_when_backup_has_no_active_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Material::create(['name' => 'Blacha DC01', 'weight' => 25.5, 'length' => 2000, 'thickness' => 2]);

        $this->postJson('/api/backup/import', [
            'format' => 'wms-backup',
            'version' => 1,
            'tables' => [
                'users' => [
                    ['id' => 1, 'name' => 'Jan Kowalski', 'email' => 'jan@test.pl', 'password' => 'x', 'role' => User::ROLE_WORKER],
                ],
                'warehouse_locations' => [],
                'materials' => [],
                'material_batches' => [],
                'material_movements' => [],
            ],
        ])->assertStatus(422);

        // Obecne dane zostaja nietkniete.
        $this->assertDatabaseHas('materials', ['name' => 'Blacha DC01']);
    }

    public function test_import_rejects_file_from_outside_the_application(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->postJson('/api/backup/import', ['cos' => 'innego'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['format', 'tables']);
    }
}
