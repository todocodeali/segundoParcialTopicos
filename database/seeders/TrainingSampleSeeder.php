<?php

namespace Database\Seeders;

use App\Enums\DataSplit;
use App\Enums\TrainingSource;
use App\Models\TrainingSample;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Importa el dataset UCI Student Performance (matemáticas), separador `;`.
 * passed = G3 >= 10. Partición 80/20 reproducible con semilla fija.
 */
class TrainingSampleSeeder extends Seeder
{
    private const SEED = 42;

    public function run(): void
    {
        $path = database_path('data/student-mat.csv');
        if (! is_file($path)) {
            throw new RuntimeException("Falta el dataset: {$path}");
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, null, ';', '"', '');
        $rows = [];

        while (($line = fgetcsv($handle, null, ';', '"', '')) !== false) {
            if (count($line) !== count($header)) {
                continue;
            }
            $r = array_combine($header, $line);
            $final = (int) $r['G3'];

            $rows[] = [
                'source' => TrainingSource::UciMat->value,
                'study_time' => (int) $r['studytime'],
                'failures' => (int) $r['failures'],
                'absences' => (int) $r['absences'],
                'grade_1' => (int) $r['G1'],
                'grade_2' => (int) $r['G2'],
                'final_grade' => $final,
                'passed' => $final >= 10,
            ];
        }
        fclose($handle);

        // Partición determinista: mismo orden aleatorio en cada ejecución.
        mt_srand(self::SEED);
        $indexes = range(0, count($rows) - 1);
        shuffle($indexes);
        $trainSize = (int) round(count($rows) * 0.8);
        $trainSet = array_flip(array_slice($indexes, 0, $trainSize));

        $now = now();
        foreach ($rows as $i => &$row) {
            $row['split'] = isset($trainSet[$i]) ? DataSplit::Train->value : DataSplit::Test->value;
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
        }
        unset($row);

        TrainingSample::where('source', TrainingSource::UciMat->value)->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            TrainingSample::insert($chunk);
        }
    }
}
