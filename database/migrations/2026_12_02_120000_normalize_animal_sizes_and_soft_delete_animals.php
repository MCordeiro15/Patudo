<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Porte dos animais só com small, medium ou large (em minúsculas, como o petsitter guarda os portes aceites)
 * e soft delete nos animais, para as reservas antigas manterem os animais que foram apagados.
 * Animal size is limited to small, medium or large, and animals are soft deleted so past bookings keep them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // "Small", "Medium" e "Large" (seeders antigos e a factory) passam a minúsculas
        DB::table('animals')->update(['size' => DB::raw('LOWER(TRIM(size))')]);

        Schema::table('animals', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('animals', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
