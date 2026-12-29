<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\Kriukarta\AssetCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('kriukarta.owner.email');
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => 'Owner', 'password' => Hash::make((string) config('kriukarta.owner.password'))],
        );
        $team = Team::query()->firstOrCreate(['slug' => 'kriukarta-studio'], ['name' => 'Kriukarta Studio']);
        TeamMember::query()->firstOrCreate(
            ['team_id' => $team->id, 'user_id' => $user->id],
            ['role' => 'owner'],
        );
        try {
            $catalog = app(AssetCatalog::class);
            $catalog->import();
        } catch (\Throwable $e) {
            $this->command?->warn('Katalog belum diimpor: '.$e->getMessage());
        }
    }
}
