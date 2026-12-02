<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\MaterialBatchController;
use App\Http\Controllers\MaterialMovementController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseLocationController;
use Illuminate\Support\Facades\Route;

// Lekki endpoint do sprawdzania, czy backend jest osiagalny (uzywany przez tryb offline w aplikacji).
Route::get('ping', function () {
	return response()->json(['status' => 'ok']);
});

Route::post('auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
	Route::get('auth/me', [AuthController::class, 'me']);
	Route::post('auth/password', [AuthController::class, 'changePassword']);
	Route::post('auth/logout', [AuthController::class, 'logout']);

	Route::get('materials', [MaterialController::class, 'index']);
	Route::get('materials/{material}', [MaterialController::class, 'show']);

	Route::get('batches', [MaterialBatchController::class, 'index']);
	Route::get('batches/suggest', [MaterialBatchController::class, 'suggestExisting']);
	Route::get('batches/{batchCode}', [MaterialBatchController::class, 'show']);
	Route::post('batches/receive-material', [MaterialBatchController::class, 'receiveMaterial']);
	Route::post('batches/receive-waste', [MaterialBatchController::class, 'receiveWaste']);
	Route::post('batches/{batch}/issue', [MaterialBatchController::class, 'issue']);
	Route::post('batches/{batch}/status', [MaterialBatchController::class, 'updateStatus']);

	Route::get('movements', [MaterialMovementController::class, 'index']);

	Route::get('reports/stock', [ReportController::class, 'stockCsv']);
	Route::get('reports/movements', [ReportController::class, 'movementsCsv']);

	Route::get('locations', [WarehouseLocationController::class, 'index']);
	Route::get('locations/{location}', [WarehouseLocationController::class, 'show']);

	Route::middleware('role:admin,kierownik')->group(function (): void {
		Route::post('materials', [MaterialController::class, 'store']);
		Route::put('materials/{material}', [MaterialController::class, 'update']);
		Route::delete('materials/{material}', [MaterialController::class, 'destroy']);

		Route::delete('batches/{batch}', [MaterialBatchController::class, 'destroy']);

		Route::post('locations', [WarehouseLocationController::class, 'store']);
		Route::put('locations/{location}', [WarehouseLocationController::class, 'update']);
		Route::delete('locations/{location}', [WarehouseLocationController::class, 'destroy']);
	});

	Route::middleware('role:admin')->group(function (): void {
		Route::get('backup/export', [BackupController::class, 'export']);
		Route::post('backup/import', [BackupController::class, 'import']);

		Route::apiResource('users', UserController::class)
			->only(['index', 'store', 'update', 'destroy']);
	});
});