<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('connected_account_id')->unique();
            $table->string('ig_user_id')->nullable();
            $table->string('username')->nullable();
            $table->string('status')->default('disconnected');
            $table->string('external_status')->nullable();
            $table->dateTime('connected_at')->nullable();
            $table->dateTime('last_verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('superseded_at')->nullable();
            $table->string('superseded_reason')->nullable();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true)) {
            DB::statement(
                'CREATE UNIQUE INDEX instagram_accounts_active_identity_unique ON instagram_accounts (user_id, ig_user_id) WHERE ig_user_id IS NOT NULL AND superseded_at IS NULL'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_accounts');
    }
};
