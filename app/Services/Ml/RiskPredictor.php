<?php

namespace App\Services\Ml;

use App\Exceptions\ModelNotAvailableException;
use App\Models\MlModel;
use Rubix\ML\Datasets\Unlabeled;
use Rubix\ML\PersistentModel;
use Rubix\ML\Persisters\Filesystem;
use Rubix\ML\Transformers\PersistentTransformer;
use Throwable;

/** Carga el modelo activo y predice. Devuelve {label, probability, model_version}. */
class RiskPredictor
{
    private ?MlModel $model = null;

    private ?PersistentModel $classifier = null;

    private ?PersistentTransformer $scaler = null;

    /** @throws ModelNotAvailableException */
    public function activeModel(): MlModel
    {
        return $this->model ??= MlModel::active()
            ->where('name', config('prediction.model_name'))
            ->first()
            ?? throw new ModelNotAvailableException('No hay un modelo de predicción activo. Entrena uno con: php artisan ml:train');
    }

    /**
     * @param  array<string, int|float>  $features
     * @return array{label: string, probability: float, model_version: string}
     *
     * @throws ModelNotAvailableException
     */
    public function predict(array $features): array
    {
        return RubixSupport::quiet(fn () => $this->doPredict($features));
    }

    private function doPredict(array $features): array
    {
        $model = $this->activeModel();
        $this->loadArtifacts($model);

        $sample = array_map(fn (string $name) => (float) $features[$name], $model->features);
        $samples = [$sample];
        $this->scaler->transform($samples);

        $probabilities = $this->classifier->proba(new Unlabeled($samples))[0];
        arsort($probabilities);
        $label = (string) array_key_first($probabilities);

        return [
            'label' => $label,
            'probability' => round((float) $probabilities[$label], 4),
            'model_version' => $model->version,
        ];
    }

    private function loadArtifacts(MlModel $model): void
    {
        if ($this->classifier !== null && $this->scaler !== null) {
            return;
        }

        $path = storage_path("app/{$model->file_path}");
        $scalerPath = RiskModelTrainer::scalerPath($path);

        if (! is_file($path) || ! is_file($scalerPath)) {
            throw new ModelNotAvailableException("Faltan los archivos del modelo {$model->version}. Vuelve a entrenar con: php artisan ml:train");
        }

        try {
            $this->classifier = PersistentModel::load(new Filesystem($path));
            $this->scaler = PersistentTransformer::load(new Filesystem($scalerPath));
        } catch (Throwable $e) {
            throw new ModelNotAvailableException("No se pudo cargar el modelo {$model->version}: {$e->getMessage()}", 0, $e);
        }
    }
}
