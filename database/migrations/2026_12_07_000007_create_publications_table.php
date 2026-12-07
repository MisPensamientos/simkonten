<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('contents')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('platform_id')->constrained('platforms')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('instagram_account_id')->nullable()->constrained('instagram_accounts')->nullOnDelete();
            $table->string('publication_url')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->string('status')->default('draft');
            $table->string('external_container_id')->nullable();
            $table->string('external_post_id')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('publish_started_at')->nullable();
            $table->string('published_via')->nullable();
            $table->timestamps();

            $table->unique(['content_id', 'platform_id', 'instagram_account_id'], 'publications_content_platform_account_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
