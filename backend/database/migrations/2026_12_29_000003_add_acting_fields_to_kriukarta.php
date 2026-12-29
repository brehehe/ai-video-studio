<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kk_segments', function (Blueprint $table) {
            $table->text('action_hint')->nullable()->after('type');
        });

        Schema::create('kk_extensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('team_id');
            $table->string('family', 60);
            $table->string('state', 60);
            $table->string('slug', 140);
            $table->text('private_path');
            $table->string('format', 10)->default('png');
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('checksum', 64)->default('');
            $table->jsonb('meta')->default('{}');
            $table->timestampsTz();
            $table->unique(['team_id', 'family', 'state']);
            $table->index(['team_id', 'family']);
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kk_extensions');
        Schema::table('kk_segments', function (Blueprint $table) {
            $table->dropColumn('action_hint');
        });
    }
};
