<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('category', 32)->default('other');
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            // Where the place came from. An external id only means something together with its source.
            $table->string('source', 32);
            $table->string('external_id', 512)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Not unique: each trip keeps its own copy, because members can rename and move places.
            $table->index(['source', 'external_id']);
        });

        Schema::create('trip_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('suggested');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['trip_id', 'place_id']);
        });

        // The SQLite test database has no PostGIS or ALTER TABLE constraints.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE places ADD CONSTRAINT places_coordinates_valid CHECK (
            (latitude IS NULL AND longitude IS NULL)
            OR (latitude IS NOT NULL AND longitude IS NOT NULL
                AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
        )');

        // Generated, so it can never drift from latitude and longitude.
        DB::statement('ALTER TABLE places ADD COLUMN location geography(Point, 4326)
            GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)::geography) STORED');
        DB::statement('CREATE INDEX places_location_gist ON places USING GIST (location)');
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_places');
        Schema::dropIfExists('places');
    }
};
