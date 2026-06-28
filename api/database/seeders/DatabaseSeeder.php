<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Admin panel login (admin.lotwise.local). Password: "password".
        User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@lotwise.local',
            'is_admin' => true,
        ]);

        // Mock lots disabled: the storefront now runs on real on-demand API data
        // (cache-through). Re-enable LotSeeder only if you want synthetic seed data.
        // $this->call(LotSeeder::class);
    }
}
