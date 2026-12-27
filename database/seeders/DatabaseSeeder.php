<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\LocalDatabaseGuard;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(LocalDatabaseGuard $guard): void
    {
        $connection = DB::getDefaultConnection();

        $guard->assertAllowed(
            app()->environment(),
            config("database.connections.{$connection}.driver"),
            config("database.connections.{$connection}.dsn")
        );

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
