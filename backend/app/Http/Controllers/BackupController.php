<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackupController extends Controller
{
    /**
     * Tabele z danymi magazynu w kolejnosci, w jakiej trzeba je wstawiac
     * (najpierw te, do ktorych odwoluja sie inne tabele).
     */
    private array $tables = [
        'users',
        'warehouse_locations',
        'materials',
        'material_batches',
        'material_movements',
    ];

    public function export(): JsonResponse
    {
        $data = [];

        // DB::table zamiast modeli - dzieki temu w pliku sa tez rekordy wycofane
        // (deleted_at) i hasla w postaci zahashowanej, czyli wszystko, co jest w bazie.
        foreach ($this->tables as $table) {
            $data[$table] = DB::table($table)->orderBy('id')->get();
        }

        $backup = [
            'format' => 'wms-backup',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'tables' => $data,
        ];

        $filename = 'kopia_bazy_' . now()->format('Y_m_d_His') . '.json';

        return response()->json($backup, 200, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ], JSON_UNESCAPED_UNICODE);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'format' => ['required', 'in:wms-backup'],
            'version' => ['required', 'integer', 'in:1'],
            'tables' => ['required', 'array'],
            'tables.users' => ['present', 'array'],
            'tables.warehouse_locations' => ['present', 'array'],
            'tables.materials' => ['present', 'array'],
            'tables.material_batches' => ['present', 'array'],
            'tables.material_movements' => ['present', 'array'],
        ], [
            'format.*' => 'Wybrany plik nie jest kopią bazy z tej aplikacji.',
            'version.*' => 'Nieobsługiwana wersja pliku kopii.',
            'tables.*' => 'Plik kopii jest niekompletny.',
        ]);

        $tables = $request->input('tables');

        // Bez aktywnego administratora po imporcie nikt nie moglby sie zalogowac do panelu.
        $hasAdmin = collect($tables['users'])->contains(function ($user) {
            return ($user['role'] ?? null) === User::ROLE_ADMIN && empty($user['deleted_at']);
        });

        if (! $hasAdmin) {
            return response()->json([
                'message' => 'Plik kopii nie zawiera żadnego aktywnego administratora. Import przerwany.',
            ], 422);
        }

        DB::transaction(function () use ($tables) {
            // Usuwamy obecne dane w odwrotnej kolejnosci niz przy wstawianiu,
            // zeby nie naruszyc kluczy obcych.
            DB::table('material_movements')->delete();
            DB::table('material_batches')->delete();
            DB::table('materials')->delete();
            DB::table('warehouse_locations')->delete();
            DB::table('personal_access_tokens')->delete();
            DB::table('users')->delete();

            foreach ($this->tables as $table) {
                // Bierzemy tylko kolumny, ktore istnieja w obecnej bazie.
                $columns = Schema::getColumnListing($table);

                $rows = collect($tables[$table])->map(function ($row) use ($columns, $table) {
                    $row = collect($row)->only($columns)->all();

                    // Lokalizacje odwoluja sie do samych siebie (parent_id),
                    // wiec rodzicow ustawiamy dopiero, gdy wszystkie juz istnieja.
                    if ($table === 'warehouse_locations') {
                        $row['parent_id'] = null;
                    }

                    return $row;
                });

                foreach ($rows->chunk(200) as $chunk) {
                    DB::table($table)->insert($chunk->values()->all());
                }
            }

            foreach ($tables['warehouse_locations'] as $location) {
                if (! empty($location['parent_id'])) {
                    DB::table('warehouse_locations')
                        ->where('id', $location['id'])
                        ->update(['parent_id' => $location['parent_id']]);
                }
            }

            // W PostgreSQL licznik id nie wie o wstawionych recznie rekordach -
            // ustawiamy go na najwiekszy id, zeby nowe rekordy nie dostaly zajetego numeru.
            if (DB::getDriverName() === 'pgsql') {
                foreach ($this->tables as $table) {
                    DB::statement(
                        "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM {$table}"
                    );
                }
            }
        });

        return response()->json([
            'message' => 'Baza danych została zaimportowana. Zaloguj się ponownie.',
            'counts' => [
                'users' => count($tables['users']),
                'warehouse_locations' => count($tables['warehouse_locations']),
                'materials' => count($tables['materials']),
                'material_batches' => count($tables['material_batches']),
                'material_movements' => count($tables['material_movements']),
            ],
        ]);
    }
}
