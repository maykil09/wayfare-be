<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('host_id')->index()->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('destination');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 32)->default('planning')->index();
            $table->string('visibility', 32)->default('private');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trip_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('role', 32)->default('member');
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->unique(['trip_id', 'user_id']);
        });

        Schema::create('trip_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete();
            $table->string('invitee_email')->index();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        // At most one open invitation per person per trip.
        DB::statement("CREATE UNIQUE INDEX trip_invitations_one_pending ON trip_invitations (trip_id, invitee_email) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_invitations');
        Schema::dropIfExists('trip_members');
        Schema::dropIfExists('trips');
    }
};
