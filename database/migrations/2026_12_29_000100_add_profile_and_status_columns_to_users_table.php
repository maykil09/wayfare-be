<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('profile_photo')->nullable()->after('password');
            $table->string('status', 32)->default('active')->index()->after('email_verified_at');
            $table->string('platform_role', 32)->default('user')->index()->after('status');
            $table->json('preferences')->nullable()->after('platform_role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropIndex(['platform_role']);
            $table->dropColumn([
                'profile_photo',
                'status',
                'platform_role',
                'preferences',
            ]);
        });
    }
};
