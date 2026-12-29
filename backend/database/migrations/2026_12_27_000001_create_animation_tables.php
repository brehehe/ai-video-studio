<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('animation_settings', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->jsonb('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('animation_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('prompt');
            $table->jsonb('options')->nullable();
            $table->string('status', 40)->default('queued')->index();
            $table->text('message')->nullable();
            $table->uuid('active_revision_id')->nullable();
            $table->uuid('active_job_id')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->jsonb('settings')->nullable();
            $table->string('prompt_hash', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'idempotency_key']);
        });

        Schema::create('animation_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('animation_projects')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('kind', 20)->default('plan');
            $table->jsonb('plan')->nullable();
            $table->jsonb('meta')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->timestamps();
            $table->unique(['project_id', 'version']);
        });

        Schema::create('animation_shots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('animation_projects')->cascadeOnDelete();
            $table->foreignUuid('revision_id')->constrained('animation_revisions')->cascadeOnDelete();
            $table->string('shot_key', 16);
            $table->unsignedInteger('position')->default(0);
            $table->jsonb('data');
            $table->unsignedInteger('duration_ms')->default(5000);
            $table->boolean('dirty')->default(false);
            $table->timestamps();
            $table->unique(['revision_id', 'shot_key']);
            $table->index(['project_id', 'position']);
        });

        Schema::create('animation_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('animation_projects')->cascadeOnDelete();
            $table->uuid('revision_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 40)->default('queued')->index();
            $table->string('stage', 30)->nullable();
            $table->unsignedInteger('progress')->default(0);
            $table->unsignedInteger('frames_total')->default(0);
            $table->text('message')->nullable();
            $table->jsonb('warnings')->nullable();
            $table->text('error')->nullable();
            $table->string('runner', 20)->default('local');
            $table->jsonb('options')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('locked_by')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->jsonb('timings')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });

        Schema::create('animation_segments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('animation_projects')->cascadeOnDelete();
            $table->uuid('revision_id')->nullable();
            $table->string('shot_key', 16);
            $table->string('kind', 20)->default('final');
            $table->string('cache_key', 64)->index();
            $table->string('path')->nullable();
            $table->unsignedInteger('frames')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('status', 20)->default('pending');
            $table->jsonb('meta')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'cache_key', 'shot_key']);
        });

        Schema::create('animation_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('asset_key', 60);
            $table->string('version', 20)->default('v001');
            $table->string('kind', 20);
            $table->string('label');
            $table->string('label_en')->nullable();
            $table->jsonb('manifest')->nullable();
            $table->string('status', 20)->default('ready');
            $table->timestamps();
            $table->unique(['asset_key', 'version']);
        });

        Schema::create('animation_voices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('voice_key', 40)->unique();
            $table->string('engine', 20);
            $table->string('model', 60);
            $table->string('label');
            $table->string('language', 10)->default('id');
            $table->string('gender', 10)->nullable();
            $table->boolean('ready')->default(true);
            $table->jsonb('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('animation_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('animation_projects')->cascadeOnDelete();
            $table->uuid('revision_id')->nullable();
            $table->uuid('job_id')->nullable();
            $table->string('kind', 20);
            $table->string('path');
            $table->string('disk', 20)->default('local');
            $table->string('mime', 80)->nullable();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->jsonb('meta')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'kind']);
        });

        Schema::create('animation_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('project_id')->nullable()->index();
            $table->uuid('job_id')->nullable();
            $table->string('stage', 30)->nullable();
            $table->string('level', 12)->default('info');
            $table->text('message');
            $table->jsonb('data')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('animation_kaggle_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('project_id')->nullable();
            $table->uuid('job_id')->nullable();
            $table->string('status', 30)->default('queued');
            $table->string('kernel')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('seconds_used')->default(0);
            $table->text('error')->nullable();
            $table->jsonb('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'animation_kaggle_runs', 'animation_events', 'animation_exports', 'animation_voices',
            'animation_assets', 'animation_segments', 'animation_jobs', 'animation_shots',
            'animation_revisions', 'animation_projects', 'animation_settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
