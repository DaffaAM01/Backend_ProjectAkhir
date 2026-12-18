<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        Admin::updateOrCreate(
            ['username' => 'admin'],
            [
                'id_nama' => 1,
                'password' => 'admin123',
                'email' => 'admin@toko.local',
                'no_telepon' => '081234567890',
            ]
        );
    }
}
