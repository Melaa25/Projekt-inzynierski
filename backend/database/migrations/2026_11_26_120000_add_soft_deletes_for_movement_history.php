<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Materialy, partie i konta nie sa juz kasowane z bazy, tylko wycofywane
     * z uzycia (kolumna deleted_at). Dzieki temu historia ruchow zostaje
     * razem z informacja, kto wykonal dana operacje.
     */
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('material_batches', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        // Baza nie pozwoli juz fizycznie usunac partii, materialu ani konta,
        // do ktorych odwoluje sie historia ruchow.
        Schema::table('material_movements', function (Blueprint $table) {
            $table->dropForeign(['material_batch_id']);
            $table->dropForeign(['user_id']);
        });

        Schema::table('material_movements', function (Blueprint $table) {
            $table->foreign('material_batch_id')->references('id')->on('material_batches')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('material_batches', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
        });

        Schema::table('material_batches', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_batches', function (Blueprint $table) {
            $table->dropForeign(['material_id']);
        });

        Schema::table('material_batches', function (Blueprint $table) {
            $table->foreign('material_id')->references('id')->on('materials')->cascadeOnDelete();
        });

        Schema::table('material_movements', function (Blueprint $table) {
            $table->dropForeign(['material_batch_id']);
            $table->dropForeign(['user_id']);
        });

        Schema::table('material_movements', function (Blueprint $table) {
            $table->foreign('material_batch_id')->references('id')->on('material_batches')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('material_batches', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
