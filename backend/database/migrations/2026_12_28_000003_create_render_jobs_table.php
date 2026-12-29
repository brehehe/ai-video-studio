<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('render_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('video_projects')->cascadeOnDelete();
            $table->uuid('scene_id')->nullable()->index();
            $table->unsignedInteger('scene_order')->nullable();
            $table->string('stage', 40)->default('motion_generation');
            $table->string('target_worker', 30)->default('colab')->index();
            $table->string('status', 30)->default('queued')->index();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->string('result_path')->nullable();
            $table->string('worker_id', 120)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('max_attempts')->default(3);
            $table->text('error_message')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'scene_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('render_jobs');
    }
};
