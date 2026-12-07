<?php

namespace App\Console\Commands;

use App\Services\Ml\RiskModelTrainer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('ml:train')]
#[Description('Entrena el modelo de riesgo académico y lo marca como versión activa')]
class TrainModel extends Command
{
    public function handle(RiskModelTrainer $trainer): int
    {
        $this->info('Entrenando modelo (train) y evaluando (test)...');

        try {
            $model = $trainer->train();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $m = $model->metrics;
        $cm = $m['confusion_matrix'];

        $this->info("Modelo {$model->name} v{$model->version} ({$model->algorithm}) activo.");
        $this->table(['Métrica', 'Valor'], [
            ['Muestras train / test', "{$m['train_samples']} / {$m['test_samples']}"],
            ['Accuracy', $m['accuracy']],
            ['Precision (clase fail)', $m['precision']],
            ['Recall (clase fail)', $m['recall']],
            ['F1 (clase fail)', $m['f1']],
            ['Matriz (TP/FP/TN/FN)', "{$cm['tp']} / {$cm['fp']} / {$cm['tn']} / {$cm['fn']}"],
        ]);
        $this->line("Archivo: storage/app/{$model->file_path}");

        return self::SUCCESS;
    }
}
