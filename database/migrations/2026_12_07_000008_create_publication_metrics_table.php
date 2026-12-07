<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained('publications')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedInteger('views')->nullable();
            $table->unsignedInteger('likes')->nullable();
            $table->unsignedInteger('comments')->nullable();
            $table->unsignedInteger('shares')->nullable();
            $table->timestamp('recorded_at')->useCurrent();

            $table->index(['publication_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_metrics');
    }
};
