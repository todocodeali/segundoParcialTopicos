<?php

namespace App\Services\Ml;

use App\Enums\DataSplit;
use App\Models\MlModel;
use App\Models\TrainingSample;
use Illuminate\Support\Facades\DB;
use Rubix\ML\Classifiers\LogisticRegression;
use Rubix\ML\Datasets\Labeled;
use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\PersistentModel;
use Rubix\ML\Persisters\Filesystem;
use Rubix\ML\Transformers\PersistentTransformer;
use Rubix\ML\Transformers\ZScaleStandardizer;
use RuntimeException;

/**
 * Entrena el clasificador de riesgo (aprueba / reprueba) con rubix/ml.
 *
 * Entrena con `split = train`, evalúa con `split = test` y guarda:
 *  - el clasificador (LogisticRegression) en storage/app/{dir}/{name}-{version}.rbx
 *  - el estandarizador de variables en ...{version}.scaler.rbx
 *  - una fila en `ml_models` (métricas incluidas), que queda como versión activa.
 *
 * Las métricas de precisión, recall y F1 se calculan para la clase de riesgo (`fail`).
 */
class RiskModelTrainer
{
    private const MIN_TRAIN_SAMPLES = 20;

    /** @param  string  $directory  carpeta relativa a storage/app */
    public function __construct(private readonly string $directory = 'models') {}

    public function train(): MlModel
    {
        return RubixSupport::quiet(fn () => $this->doTrain());
    }

    private function doTrain(): MlModel
    {
        $features = config('prediction.features');
        $name = config('prediction.model_name');

        [$trainSamples, $trainLabels] = $this->load(DataSplit::Train, $features);
        [$testSamples, $testLabels] = $this->load(DataSplit::Test, $features);

        if (count($trainSamples) < self::MIN_TRAIN_SAMPLES) {
            throw new RuntimeException('Hay muy pocas muestras de entrenamiento. Ejecuta: php artisan migrate:fresh --seed');
        }
        if (count($testSamples) === 0) {
            throw new RuntimeException('No hay muestras de prueba (split = test).');
        }
        if (count(array_unique($trainLabels)) < 2) {
            throw new RuntimeException('Las muestras de entrenamiento deben incluir aprobados y reprobados.');
        }

        $version = $this->nextVersion($name);
        $relativePath = "{$this->directory}/{$name}-{$version}.rbx";
        $absolutePath = storage_path("app/{$relativePath}");
        $scalerPath = $this->scalerPath($absolutePath);

        if (! is_dir(dirname($absolutePath))) {
            mkdir(dirname($absolutePath), 0775, true);
        }

        // Estandarizar: absences llega a 93 y las notas a 20, así el descenso de gradiente converge mejor.
        $scaler = new PersistentTransformer(new ZScaleStandardizer, new Filesystem($scalerPath));
        $train = new Labeled($trainSamples, $trainLabels);
        $scaler->fit($train);
        $train->apply($scaler);
        $scaler->save();

        $classifier = new PersistentModel(new LogisticRegression, new Filesystem($absolutePath));
        $classifier->train($train);
        $classifier->save();

        $scaledTest = $testSamples;
        $scaler->transform($scaledTest);
        $predicted = $classifier->predict(new Unlabeled($scaledTest));

        $metrics = $this->metrics($testLabels, $predicted) + [
            'train_samples' => count($trainSamples),
            'test_samples' => count($testSamples),
        ];

        return DB::transaction(function () use ($name, $version, $features, $metrics, $relativePath) {
            // Solo un modelo activo por nombre (índice único parcial).
            MlModel::where('name', $name)->where('is_active', true)->update(['is_active' => false]);

            return MlModel::create([
                'name' => $name,
                'version' => $version,
                'algorithm' => 'LogisticRegression',
                'features' => $features,
                'metrics' => $metrics,
                'file_path' => $relativePath,
                'is_active' => true,
                'trained_at' => now(),
            ]);
        });
    }

    /** Ruta del estandarizador a partir de la del clasificador. */
    public static function scalerPath(string $modelPath): string
    {
        return preg_replace('/\.rbx$/', '.scaler.rbx', $modelPath);
    }

    /** @return array{0: list<list<float>>, 1: list<string>} */
    private function load(DataSplit $split, array $features): array
    {
        $samples = [];
        $labels = [];

        TrainingSample::where('split', $split->value)->orderBy('id')->each(function (TrainingSample $s) use (&$samples, &$labels, $features) {
            $samples[] = array_map(fn (string $f) => (float) $s->{$f}, $features);
            $labels[] = $s->passed ? 'pass' : 'fail';
        });

        return [$samples, $labels];
    }

    private function nextVersion(string $name): string
    {
        $patch = MlModel::where('name', $name)->count() + 1;

        while (MlModel::where('name', $name)->where('version', "1.0.{$patch}")->exists()) {
            $patch++;
        }

        return "1.0.{$patch}";
    }

    /** @param list<string> $expected @param list<string> $predicted */
    private function metrics(array $expected, array $predicted): array
    {
        $tp = $fp = $tn = $fn = 0; // positivo = 'fail' (estudiante en riesgo)
        foreach ($expected as $i => $actual) {
            $guess = $predicted[$i];
            match (true) {
                $actual === 'fail' && $guess === 'fail' => $tp++,
                $actual === 'pass' && $guess === 'fail' => $fp++,
                $actual === 'pass' && $guess === 'pass' => $tn++,
                default => $fn++,
            };
        }

        $precision = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
        $recall = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
        $f1 = ($precision + $recall) > 0 ? 2 * $precision * $recall / ($precision + $recall) : 0.0;

        return [
            'accuracy' => round(($tp + $tn) / max(1, count($expected)), 4),
            'precision' => round($precision, 4),
            'recall' => round($recall, 4),
            'f1' => round($f1, 4),
            'positive_class' => 'fail',
            'confusion_matrix' => ['tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn],
        ];
    }
}
