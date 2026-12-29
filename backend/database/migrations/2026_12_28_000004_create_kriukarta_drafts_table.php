<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kriukarta_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('concept');
            $table->text('logline')->nullable();
            $table->unsignedSmallInteger('duration_sec')->default(30);
            $table->string('ratio', 8)->default('16:9');
            $table->string('caption', 24)->default('burned_and_srt');
            $table->string('title_mode', 12)->default('hook');
            $table->jsonb('cast_ids')->nullable();
            $table->jsonb('scenes')->nullable();
            $table->string('status', 20)->default('generating')->index();
            $table->text('error')->nullable();
            $table->uuid('assembled_project_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kriukarta_drafts');
    }
};
