<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Tres usuarios de demostración. Contraseña de todos: password */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['Administrador', 'admin@demo.test', UserRole::Admin],
            ['Tutor Demo', 'tutor@demo.test', UserRole::Tutor],
            ['Estudiante Demo', 'estudiante@demo.test', UserRole::Student],
        ];

        foreach ($users as [$name, $email, $role]) {
            User::unguarded(fn () => User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => 'password', 'role' => $role, 'email_verified_at' => now()],
            ));
        }
    }
}
