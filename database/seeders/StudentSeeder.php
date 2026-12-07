<?php

namespace Database\Seeders;

use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Diez estudiantes ficticios: los 5 del script SQL más 5 generados con la factory. */
class StudentSeeder extends Seeder
{
    public function run(): void
    {
        $tutor = User::where('email', 'tutor@demo.test')->firstOrFail();
        $demo = User::where('email', 'estudiante@demo.test')->firstOrFail();

        $fixed = [
            ['EST-001', 'Estudiante Demo', 'Ingeniería de Sistemas', 5, $demo->id],
            ['EST-002', 'Ana Rojas', 'Ingeniería de Sistemas', 3, null],
            ['EST-003', 'Carlos Méndez', 'Ingeniería Industrial', 4, null],
            ['EST-004', 'Lucía Fernández', 'Ingeniería de Sistemas', 2, null],
            ['EST-005', 'Diego Vargas', 'Ingeniería Comercial', 6, null],
        ];

        foreach ($fixed as [$code, $name, $program, $semester, $userId]) {
            Student::updateOrCreate(['code' => $code], [
                'user_id' => $userId,
                'tutor_id' => $tutor->id,
                'full_name' => $name,
                'program' => $program,
                'semester' => $semester,
            ]);
        }

        foreach (range(6, 10) as $n) {
            $code = sprintf('EST-%03d', $n);
            if (! Student::where('code', $code)->exists()) {
                Student::factory()->create(['code' => $code, 'tutor_id' => $tutor->id]);
            }
        }
    }
}
