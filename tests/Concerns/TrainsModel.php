<?php

namespace Tests\Concerns;

use App\Models\MlModel;
use App\Services\Ml\RiskModelTrainer;
use Database\Seeders\TrainingSampleSeeder;
use Illuminate\Support\Facades\File;

/** Entrena un modelo real con el dataset UCI, en una carpeta aparte que se borra al terminar. */
trait TrainsModel
{
    private const TEST_MODELS_DIR = 'models/testing';

    protected function trainModel(): MlModel
    {
        $this->seed(TrainingSampleSeeder::class);

        return (new RiskModelTrainer(self::TEST_MODELS_DIR))->train();
    }

    protected function cleanModelFiles(): void
    {
        File::deleteDirectory(storage_path('app/'.self::TEST_MODELS_DIR));
    }
}
