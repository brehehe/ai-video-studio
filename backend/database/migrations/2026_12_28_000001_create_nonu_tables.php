<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('gender', 16)->nullable();
            $table->enum('style_type', ['3d_cartoon', 'human_realistic'])->default('3d_cartoon');
            $table->boolean('is_saved')->default(false)->index();
            $table->text('asset_path')->nullable();
            $table->string('voice_profile_id', 40)->nullable();
            $table->text('prompt_dna')->nullable();
            $table->text('description')->nullable();
            $table->jsonb('aliases')->nullable();
            $table->jsonb('appearance')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'is_saved']);
            $table->index('name');
        });

        Schema::create('video_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('narrative_raw')->nullable();
            $table->enum('visual_style', ['3d_cartoon', 'human_realistic'])->default('3d_cartoon');
            $table->enum('status', ['draft', 'processing', 'rendering_kaggle', 'completed', 'failed'])->default('draft')->index();
            $table->text('output_mp4_path')->nullable();
            $table->string('stage', 30)->nullable();
            $table->unsignedInteger('progress')->default(0);
            $table->text('message')->nullable();
            $table->jsonb('options')->nullable();
            $table->jsonb('settings')->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
        });

        Schema::create('project_scenes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('video_projects')->cascadeOnDelete();
            $table->unsignedInteger('scene_order')->default(1);
            $table->text('narration_text')->nullable();
            $table->text('illustration_image_path')->nullable();
            $table->jsonb('parsed_scene_prompt')->nullable();
            $table->float('duration_sec')->default(5);
            $table->timestamps();
            $table->unique(['project_id', 'scene_order']);
        });

        Schema::create('scene_characters', function (Blueprint $table): void {
            $table->foreignUuid('scene_id')->constrained('project_scenes')->cascadeOnDelete();
            $table->foreignUuid('character_id')->constrained('characters')->cascadeOnDelete();
            $table->string('action_emotion')->nullable();
            $table->timestamps();
            $table->primary(['scene_id', 'character_id']);
        });

        // Pustaka karakter global bawaan (bisa dipakai lintas proyek/pengguna).
        $now = now();
        $presets = [
            ['Sari', 28, 'perempuan', 'F1', ['shirt' => '2F7FC1', 'pants' => '6E3550', 'hair' => 'kuncir', 'hair_color' => '241D1C']],
            ['Jaka', 32, 'laki-laki', 'M2', ['shirt' => '3F7F5F', 'pants' => '2C3550', 'hair' => 'pendek', 'hair_color' => '201A18']],
            ['Penjual Bakso', 56, 'laki-laki', 'M1', ['shirt' => 'E9DCC0', 'pants' => '343B4A', 'hair' => 'pendek', 'hair_color' => '2A2320', 'apron' => '2F72B8', 'face' => 'kumis']],
            ['Dika', 10, 'laki-laki', 'M5', ['shirt' => 'F2B824', 'pants' => '2C3E5E', 'hair' => 'jambul', 'hair_color' => '231C1B']],
            ['Bu Guru', 38, 'perempuan', 'F2', ['shirt' => '6C4FA6', 'pants' => '2F2B45', 'hair' => 'sanggul', 'hair_color' => '2A201D', 'face' => 'kacamata']],
        ];
        foreach ($presets as [$name, $age, $gender, $voice, $look]) {
            $id = (string) Str::uuid();
            DB::table('characters')->insert([
                'id' => $id, 'user_id' => null, 'name' => $name, 'age' => $age, 'gender' => $gender,
                'style_type' => '3d_cartoon', 'is_saved' => true, 'asset_path' => null,
                'voice_profile_id' => $voice,
                'prompt_dna' => $name . ', ' . $age . ' tahun, gaya kartun 3D, ' . ($gender === 'perempuan' ? 'perempuan' : 'laki-laki') . ', pakaian ' . $look['shirt'] . '.',
                'description' => 'Karakter pustaka bawaan NONU Studio.',
                'aliases' => json_encode(array_values(array_unique([Str::lower($name), '@' . Str::slug($name, ''), Str::slug($name, '')]))),
                'appearance' => json_encode($look),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scene_characters');
        Schema::dropIfExists('project_scenes');
        Schema::dropIfExists('video_projects');
        Schema::dropIfExists('characters');
    }
};
