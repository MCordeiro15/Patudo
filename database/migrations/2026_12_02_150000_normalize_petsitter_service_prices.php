<?php

use App\Models\Petsitter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('petsitter_services')
            ->where('price', '<', Petsitter::MIN_PRICE_PER_DAY)
            ->update(['price' => Petsitter::MIN_PRICE_PER_DAY]);

        DB::table('petsitter_services')
            ->where('price', '>', Petsitter::MAX_PRICE_PER_DAY)
            ->update(['price' => Petsitter::MAX_PRICE_PER_DAY]);
    }

    public function down(): void
    {
        // The original prices cannot be restored after normalization.
    }
};
