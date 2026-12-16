<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->create([
            'keycloak_issuer' => null,
            'keycloak_sub' => null,
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
