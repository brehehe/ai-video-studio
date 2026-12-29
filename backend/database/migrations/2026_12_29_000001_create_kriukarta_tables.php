<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestampsTz();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('user_id');
            $table->string('role', 20)->default('editor'); // owner, admin, editor, viewer
            $table->timestampsTz();
            $table->unique(['team_id', 'user_id']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('kk_catalogs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->string('version', 40);
            $table->string('fingerprint', 128);
            $table->string('manifest_hash', 128)->nullable();
            $table->timestampsTz();
            $table->unique(['team_id', 'version']);
            $table->unique(['team_id', 'id']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
        });

        Schema::create('kk_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('catalog_id');
            $table->string('kind', 40);
            $table->string('logical_id', 191);
            $table->string('variant', 191)->default('');
            $table->text('relative_path');
            $table->unsignedBigInteger('bytes');
            $table->string('checksum', 64);
            $table->jsonb('meta')->default('{}');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['catalog_id', 'relative_path']);
            $table->unique(['team_id', 'id']);
            $table->index(['team_id', 'catalog_id', 'kind', 'logical_id'], 'kk_asset_lookup');
            $table->foreign(['team_id', 'catalog_id'])->references(['team_id', 'id'])->on('kk_catalogs')->cascadeOnDelete();
        });

        Schema::create('kk_characters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('catalog_id');
            $table->string('slug', 80);
            $table->smallInteger('source_index');
            $table->string('kind', 20); // human|pet
            $table->jsonb('profile')->default('{}');
            $table->timestampsTz();
            $table->unique(['catalog_id', 'slug']);
            $table->unique(['catalog_id', 'source_index']);
            $table->unique(['team_id', 'id']);
            $table->foreign(['team_id', 'catalog_id'])->references(['team_id', 'id'])->on('kk_catalogs')->cascadeOnDelete();
        });

        Schema::create('kk_pools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->string('provider_workspace_id', 128);
            $table->string('billing_scope')->default('workspace');
            $table->string('tier')->nullable();
            $table->string('unit')->default('credits');
            $table->decimal('plan_limit', 20, 6)->nullable();
            $table->decimal('plan_used', 20, 6)->nullable();
            $table->timestampTz('reset_at')->nullable();
            $table->timestampTz('sync_at')->nullable();
            $table->decimal('safety_floor', 20, 6)->default(0);
            $table->string('status')->default('pending');
            $table->jsonb('meta')->default('{}');
            $table->timestampsTz();
            $table->unique(['team_id', 'provider_workspace_id']);
            $table->unique(['team_id', 'id']);
            $table->index(['team_id', 'billing_scope'], 'kk_billing_scope');
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
        });

        Schema::create('kk_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('pool_id')->nullable();
            $table->string('label', 80);
            $table->text('ciphertext');
            $table->string('kek_version', 20)->default('v1');
            $table->string('hmac_fingerprint', 64);
            $table->string('masked_suffix', 4);
            $table->string('purpose', 80)->default('production');
            $table->string('environment', 30)->default('production');
            $table->smallInteger('priority')->default(10);
            $table->string('service_account_user_id', 128)->nullable();
            $table->string('provider_key_id', 128)->nullable();
            $table->boolean('enabled')->default(false);
            $table->string('status', 40)->default('pending');
            $table->decimal('own_limit', 20, 6)->nullable();
            $table->decimal('own_used', 20, 6)->nullable();
            $table->decimal('internal_cap', 20, 6)->nullable();
            $table->timestampTz('sync_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('cooldown_until')->nullable();
            $table->jsonb('allowed_permissions')->default('[]');
            $table->jsonb('capabilities')->default('{}');
            $table->text('problem')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['team_id', 'hmac_fingerprint']);
            $table->unique(['team_id', 'id']);
            $table->unique(['team_id', 'pool_id', 'id']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->foreign(['team_id', 'pool_id'])->references(['team_id', 'id'])->on('kk_pools')->nullOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX kk_key_remote ON kk_keys (team_id, pool_id, provider_key_id) WHERE provider_key_id IS NOT NULL AND deleted_at IS NULL");
        DB::statement("CREATE INDEX kk_candidate ON kk_keys (team_id, pool_id, environment, priority) WHERE enabled AND deleted_at IS NULL");

        Schema::create('kk_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('pool_id');
            $table->uuid('key_id')->nullable();
            $table->timestampTz('observed_at');
            $table->string('scope', 40);
            $table->string('unit', 20)->default('credits');
            $table->string('source', 40);
            $table->string('limit_kind', 40);
            $table->decimal('observed_limit', 20, 6)->nullable();
            $table->decimal('observed_usage', 20, 6)->nullable();
            $table->timestampTz('reset_at')->nullable();
            $table->string('period_id', 80)->nullable();
            $table->jsonb('sanitized')->default('{}');
            $table->timestampsTz();
            $table->index(['team_id', 'pool_id', 'key_id', 'observed_at'], 'kk_latest');
            $table->foreign(['team_id', 'pool_id'])->references(['team_id', 'id'])->on('kk_pools')->cascadeOnDelete();
            $table->foreign(['team_id', 'pool_id', 'key_id'])->references(['team_id', 'pool_id', 'id'])->on('kk_keys')->cascadeOnDelete();
        });

        Schema::create('kk_voices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('pool_id');
            $table->string('voice_id', 128);
            $table->string('name');
            $table->jsonb('attributes')->default('{}');
            $table->string('access_status', 40)->default('unknown');
            $table->timestampTz('last_seen');
            $table->timestampsTz();
            $table->unique(['pool_id', 'voice_id']);
            $table->unique(['team_id', 'id']);
            $table->unique(['team_id', 'pool_id', 'id']);
            $table->foreign(['team_id', 'pool_id'])->references(['team_id', 'id'])->on('kk_pools')->cascadeOnDelete();
        });

        Schema::create('kk_key_voices', function (Blueprint $table) {
            $table->uuid('team_id');
            $table->uuid('pool_id');
            $table->uuid('key_id');
            $table->uuid('voice_row_id');
            $table->string('status', 30)->default('accessible');
            $table->timestampTz('checked_at');
            $table->primary(['key_id', 'voice_row_id']);
            $table->foreign(['team_id', 'pool_id', 'key_id'])->references(['team_id', 'pool_id', 'id'])->on('kk_keys')->cascadeOnDelete();
            $table->foreign(['team_id', 'pool_id', 'voice_row_id'])->references(['team_id', 'pool_id', 'id'])->on('kk_voices')->cascadeOnDelete();
        });

        Schema::create('kk_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->string('key', 80);
            $table->jsonb('value')->default('{}');
            $table->timestampsTz();
            $table->unique(['team_id', 'key']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
        });

        Schema::create('kk_cast', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->string('series_slug', 60)->default('kriukarta');
            $table->integer('version')->default(1);
            $table->string('role_slug', 80);
            $table->uuid('voice_row_id');
            $table->string('model_id', 80)->default('eleven_multilingual_v2');
            $table->jsonb('settings')->default('{}');
            $table->boolean('approved')->default(false);
            $table->string('source', 40)->default('admin');
            $table->string('fallback', 80)->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['team_id', 'series_slug', 'version', 'role_slug']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->foreign(['team_id', 'voice_row_id'])->references(['team_id', 'id'])->on('kk_voices')->cascadeOnDelete();
        });

        Schema::create('kk_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('owner_id');
            $table->string('title', 100);
            $table->uuid('latest_revision_id')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();
            $table->unique(['team_id', 'id']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('kk_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('project_id');
            $table->integer('revision_no');
            $table->string('title', 100);
            $table->text('narrative');
            $table->jsonb('profile')->default('{}');
            $table->integer('cast_version')->default(0);
            $table->uuid('catalog_id');
            $table->string('manifest_hash', 64);
            $table->string('hash_input', 64);
            $table->string('status', 40)->default('draft');
            $table->smallInteger('progress')->default(0);
            $table->text('stage_message')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->string('idempotency_key', 128);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->unique(['project_id', 'revision_no']);
            $table->unique(['team_id', 'id']);
            $table->unique(['team_id', 'idempotency_key']);
            $table->foreign(['team_id', 'project_id'])->references(['team_id', 'id'])->on('kk_projects')->cascadeOnDelete();
            $table->foreign(['team_id', 'catalog_id'])->references(['team_id', 'id'])->on('kk_catalogs')->cascadeOnDelete();
        });

        Schema::create('kk_segments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('revision_id');
            $table->integer('seq');
            $table->integer('source_start');
            $table->integer('source_end');
            $table->text('raw_text');
            $table->text('spoken_text');
            $table->text('display_text');
            $table->string('type', 20)->default('narration');
            $table->string('speaker', 20)->default('-1');
            $table->jsonb('voice_snapshot')->default('{}');
            $table->bigInteger('sample_start')->nullable();
            $table->bigInteger('sample_end')->nullable();
            $table->string('cache_key')->default('');
            $table->string('status', 30)->default('pending');
            $table->jsonb('alignment')->nullable();
            $table->text('audio_path')->nullable();
            $table->decimal('cost_estimate', 20, 6)->default(0);
            $table->decimal('cost_actual', 20, 6)->nullable();
            $table->boolean('cache_hit')->default(false);
            $table->timestampsTz();
            $table->unique(['team_id', 'revision_id', 'id']);
            $table->unique(['revision_id', 'seq']);
            $table->foreign(['team_id', 'revision_id'])->references(['team_id', 'id'])->on('kk_revisions')->cascadeOnDelete();
        });

        Schema::create('kk_shots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('revision_id');
            $table->integer('seq');
            $table->jsonb('shot');
            $table->bigInteger('frame_start')->nullable();
            $table->bigInteger('frame_end')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestampsTz();
            $table->unique(['revision_id', 'seq']);
            $table->foreign(['team_id', 'revision_id'])->references(['team_id', 'id'])->on('kk_revisions')->cascadeOnDelete();
        });

        Schema::create('kk_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('pool_id');
            $table->uuid('key_id');
            $table->uuid('revision_id')->nullable();
            $table->uuid('segment_id')->nullable();
            $table->string('operation_id', 191);
            $table->string('purpose', 40)->default('production');
            $table->string('period_id', 80);
            $table->decimal('estimated', 20, 6);
            $table->decimal('actual', 20, 6)->nullable();
            $table->string('unit', 20)->default('credits');
            $table->string('state', 30)->default('pending');
            $table->timestampTz('reflected_at')->nullable();
            $table->timestampsTz();
            $table->unique(['team_id', 'operation_id']);
            $table->unique(['team_id', 'id']);
            $table->index(['team_id', 'pool_id', 'key_id', 'period_id', 'state'], 'kk_held');
            $table->foreign(['team_id', 'pool_id', 'key_id'])->references(['team_id', 'pool_id', 'id'])->on('kk_keys')->cascadeOnDelete();
            $table->foreign(['team_id', 'revision_id'])->references(['team_id', 'id'])->on('kk_revisions')->nullOnDelete();
            $table->foreign(['team_id', 'revision_id', 'segment_id'])->references(['team_id', 'revision_id', 'id'])->on('kk_segments')->nullOnDelete();
        });

        Schema::create('kk_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('reservation_id');
            $table->integer('attempt')->default(1);
            $table->uuid('trace_id');
            $table->string('provider_request_id', 191)->nullable();
            $table->string('body_hash', 64);
            $table->string('status', 40);
            $table->string('error_code', 80)->nullable();
            $table->timestampTz('retry_at')->nullable();
            $table->timestampsTz();
            $table->unique(['reservation_id', 'attempt']);
            $table->foreign(['team_id', 'reservation_id'])->references(['team_id', 'id'])->on('kk_reservations')->cascadeOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX kk_remote_request ON kk_requests (team_id, provider_request_id) WHERE provider_request_id IS NOT NULL");

        Schema::create('kk_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('revision_id')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->string('stage', 60);
            $table->smallInteger('progress')->nullable();
            $table->jsonb('safe_fields')->default('{}');
            $table->timestampTz('created_at');
            $table->index(['team_id', 'revision_id', 'created_at'], 'kk_event_feed');
            $table->foreign(['team_id', 'revision_id'])->references(['team_id', 'id'])->on('kk_revisions')->cascadeOnDelete();
        });

        Schema::create('kk_artifacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->uuid('revision_id');
            $table->string('kind', 40);
            $table->text('private_path');
            $table->string('checksum', 64);
            $table->unsignedBigInteger('bytes');
            $table->timestampTz('expires_at')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
            $table->unique(['revision_id', 'private_path']);
            $table->unique(['team_id', 'id']);
            $table->foreign(['team_id', 'revision_id'])->references(['team_id', 'id'])->on('kk_revisions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['kk_artifacts', 'kk_events', 'kk_requests', 'kk_reservations', 'kk_shots', 'kk_segments', 'kk_revisions', 'kk_projects', 'kk_cast', 'kk_settings', 'kk_key_voices', 'kk_voices', 'kk_snapshots', 'kk_keys', 'kk_pools', 'kk_characters', 'kk_assets', 'kk_catalogs', 'team_members', 'teams'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
