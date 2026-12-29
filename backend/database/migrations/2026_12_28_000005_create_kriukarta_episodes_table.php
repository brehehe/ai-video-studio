<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kriukarta_episodes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('episode_key', 80);
            $table->string('title')->nullable();
            $table->jsonb('payload');
            $table->string('status', 20)->default('draft')->index();
            $table->uuid('rendered_project_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'episode_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kriukarta_episodes');
    }
};
