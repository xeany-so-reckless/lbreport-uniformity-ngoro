<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Role supervisor sudah bisa akses Sebelum, Setelah, dan Hanging
        $role = Role::updateOrCreate(['name' => 'supervisor'], ['label' => 'Supervisor']);

        $user = User::updateOrCreate(
            ['employee_code' => 'SPVNGORO'],
            ['name' => 'SPV Ngoro', 'password' => '1234'] // di-hash otomatis oleh cast model
        );

        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
