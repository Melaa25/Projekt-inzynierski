<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialBatch;
use App\Models\MaterialMovement;
use App\Models\User;
use App\Models\WarehouseLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Historia ruchow musi zostac razem z wykonawca operacji, takze po wycofaniu
 * z uzycia materialu, partii albo konta uzytkownika.
 */
class HistoryPreservationTest extends TestCase
{
    use RefreshDatabase;

    private User $worker;
    private User $manager;
    private Material $material;
    private WarehouseLocation $shelf;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worker = User::factory()->create([
            'name' => 'Jan Kowalski',
            'role' => User::ROLE_WORKER,
            'password' => Hash::make('tajnehaslo'),
        ]);
        $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->material = Material::create([
            'name' => 'Blacha DC01',
            'weight' => 25.5,
            'length' => 2000,
            'thickness' => 2,
        ]);

        $this->shelf = WarehouseLocation::create(['code' => 'S1-R1-P1', 'name' => 'Półka 1', 'type' => 'polka']);
    }

    public function test_withdrawn_batch_keeps_movements_with_performer(): void
    {
        $batch = $this->receiveAsWorker();

        Sanctum::actingAs($this->manager);
        $this->deleteJson('/api/batches/'.$batch['id'])->assertOk();

        $this->assertSoftDeleted('material_batches', ['id' => $batch['id']]);
        $this->assertDatabaseCount('material_movements', 1);

        $this->getJson('/api/movements')
            ->assertOk()
            ->assertJsonPath('data.0.batch.batch_code', 'BL-0001')
            ->assertJsonPath('data.0.user.name', 'Jan Kowalski');
    }

    public function test_withdrawn_account_stays_in_history_and_cannot_log_in(): void
    {
        $this->receiveAsWorker();

        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $this->deleteJson('/api/users/'.$this->worker->id)->assertOk();

        $this->assertSoftDeleted('users', ['id' => $this->worker->id]);
        $this->assertDatabaseHas('material_movements', ['user_id' => $this->worker->id]);

        $this->getJson('/api/movements')->assertJsonPath('data.0.user.name', 'Jan Kowalski');
        $this->getJson('/api/users')->assertJsonMissing(['login' => $this->worker->login]);

        $this->postJson('/api/auth/login', [
            'login' => $this->worker->login,
            'password' => 'tajnehaslo',
        ])->assertStatus(422);
    }

    public function test_withdrawn_material_keeps_batches_history_and_name(): void
    {
        $batch = $this->receiveAsWorker();

        Sanctum::actingAs($this->manager);
        $this->deleteJson('/api/materials/'.$this->material->id)->assertOk();

        $this->assertSoftDeleted('materials', ['id' => $this->material->id]);
        $this->assertSoftDeleted('material_batches', ['id' => $batch['id']]);
        $this->assertDatabaseCount('material_movements', 1);

        $this->getJson('/api/movements')->assertJsonPath('data.0.batch.material.name', 'Blacha DC01');

        // Wycofanego materialu nie da sie juz przyjac na magazyn.
        $this->postJson('/api/batches/receive-material', [
            'material_id' => $this->material->id,
            'quantity' => 5,
            'location_id' => $this->shelf->id,
        ])->assertStatus(422)->assertJsonValidationErrors('material_id');
    }

    public function test_code_of_withdrawn_batch_is_not_given_again(): void
    {
        $batch = $this->receiveAsWorker();

        MaterialBatch::find($batch['id'])->delete();

        Sanctum::actingAs($this->worker);
        $this->postJson('/api/batches/receive-material', [
            'material_id' => $this->material->id,
            'quantity' => 3,
            'location_id' => $this->shelf->id,
        ])->assertCreated()->assertJsonPath('batch_code', 'BL-0002');
    }

    public function test_database_does_not_allow_removing_batch_with_history(): void
    {
        $batch = $this->receiveAsWorker();

        $this->expectException(\Illuminate\Database\QueryException::class);

        MaterialBatch::find($batch['id'])->forceDelete();
    }

    private function receiveAsWorker(): array
    {
        Sanctum::actingAs($this->worker);

        return $this->postJson('/api/batches/receive-material', [
            'material_id' => $this->material->id,
            'quantity' => 10,
            'location_id' => $this->shelf->id,
        ])->assertCreated()->json();
    }
}
