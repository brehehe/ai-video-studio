<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE characters DROP CONSTRAINT IF EXISTS characters_style_type_check');
        DB::statement("ALTER TABLE characters ADD CONSTRAINT characters_style_type_check CHECK (style_type IN ('3d_cartoon','2d_cartoon','human_realistic'))");
        DB::statement('ALTER TABLE video_projects DROP CONSTRAINT IF EXISTS video_projects_visual_style_check');
        DB::statement("ALTER TABLE video_projects ADD CONSTRAINT video_projects_visual_style_check CHECK (visual_style IN ('3d_cartoon','2d_cartoon','human_realistic'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE characters DROP CONSTRAINT IF EXISTS characters_style_type_check');
        DB::statement("ALTER TABLE characters ADD CONSTRAINT characters_style_type_check CHECK (style_type IN ('3d_cartoon','human_realistic'))");
        DB::statement('ALTER TABLE video_projects DROP CONSTRAINT IF EXISTS video_projects_visual_style_check');
        DB::statement("ALTER TABLE video_projects ADD CONSTRAINT video_projects_visual_style_check CHECK (visual_style IN ('3d_cartoon','human_realistic'))");
    }
};
