<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_place_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->smallInteger('value');
            $table->timestamps();

            $table->unique(['trip_place_id', 'user_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE place_votes ADD CONSTRAINT place_votes_value_valid CHECK (value IN (-1, 1))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('place_votes');
    }
};
