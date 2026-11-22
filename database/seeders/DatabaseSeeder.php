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
        $this->call([
            SettingsSeeder::class,
            FaqSeeder::class,
            ProductSeeder::class,
        ]);

        if (! app()->environment('production')) {
            User::query()->firstOrCreate(
                ['email' => 'admin@example.com'],
                ['name' => 'Local Admin', 'password' => 'password', 'is_active' => true],
            );
        }
    }
}
