<?php

namespace Tests\Feature;

use App\Models\MlModel;
use App\Services\Ml\RiskModelTrainer;
use App\Services\Ml\RiskPredictor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TrainsModel;
use Tests\TestCase;

class TrainModelTest extends TestCase
{
    use RefreshDatabase, TrainsModel;

    protected function tearDown(): void
    {
        $this->cleanModelFiles();
        parent::tearDown();
    }

    public function test_training_stores_metrics_and_marks_the_model_active(): void
    {
        $model = $this->trainModel();

        $this->assertTrue($model->is_active);
        $this->assertSame('LogisticRegression', $model->algorithm);
        $this->assertSame(['study_time', 'failures', 'absences', 'grade_1', 'grade_2'], $model->features);
        $this->assertSame(316, $model->metrics['train_samples']);
        $this->assertSame(79, $model->metrics['test_samples']);
        $this->assertGreaterThan(0.8, $model->metrics['accuracy']);
        $this->assertFileExists(storage_path('app/'.$model->file_path));
    }

    public function test_retraining_keeps_a_single_active_version(): void
    {
        $first = $this->trainModel();
        $second = (new RiskModelTrainer('models/testing'))->train();

        $this->assertNotSame($first->version, $second->version);
        $this->assertSame(1, MlModel::active()->count());
        $this->assertTrue($second->fresh()->is_active);
        $this->assertFalse($first->fresh()->is_active);
    }

    public function test_predictor_returns_label_probability_and_version(): void
    {
        $model = $this->trainModel();

        $result = (new RiskPredictor)->predict(['study_time' => 2, 'failures' => 0, 'absences' => 4, 'grade_1' => 12, 'grade_2' => 13]);

        $this->assertSame(['label', 'probability', 'model_version'], array_keys($result));
        $this->assertSame($model->version, $result['model_version']);
    }

    public function test_training_fails_clearly_without_samples(): void
    {
        $this->expectExceptionMessage('muy pocas muestras');

        (new RiskModelTrainer('models/testing'))->train();
    }
}
