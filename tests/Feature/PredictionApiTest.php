<?php

namespace Tests\Feature;

use App\Models\Prediction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TrainsModel;
use Tests\TestCase;

class PredictionApiTest extends TestCase
{
    use RefreshDatabase, TrainsModel;

    private const VALID = ['study_time' => 2, 'failures' => 0, 'absences' => 4, 'grade_1' => 12, 'grade_2' => 13];

    protected function setUp(): void
    {
        parent::setUp();
        config(['prediction.token' => 'test-token', 'prediction.force_fail' => false]);
    }

    protected function tearDown(): void
    {
        $this->cleanModelFiles();
        parent::tearDown();
    }

    private function predict(array $payload, string $token = 'test-token')
    {
        return $this->withToken($token)->postJson('/api/v1/predict', $payload);
    }

    public function test_valid_request_returns_real_prediction_and_is_recorded(): void
    {
        $model = $this->trainModel();

        $response = $this->predict(self::VALID)->assertOk()
            ->assertJsonStructure(['label', 'probability', 'model_version', 'prediction_id'])
            ->assertJsonPath('model_version', $model->version);

        $this->assertContains($response->json('label'), ['pass', 'fail']);
        $this->assertGreaterThanOrEqual(0.5, $response->json('probability'));
        $this->assertLessThanOrEqual(1, $response->json('probability'));

        $this->assertDatabaseHas('predictions', [
            'id' => $response->json('prediction_id'),
            'ml_model_id' => $model->id,
            'status' => 'ok',
            'predicted_label' => $response->json('label'),
        ]);
    }

    public function test_strong_and_weak_students_get_different_labels(): void
    {
        $this->trainModel();

        $strong = $this->predict(['study_time' => 3, 'failures' => 0, 'absences' => 0, 'grade_1' => 18, 'grade_2' => 18]);
        $weak = $this->predict(['study_time' => 1, 'failures' => 3, 'absences' => 30, 'grade_1' => 3, 'grade_2' => 2]);

        $this->assertSame('pass', $strong->json('label'));
        $this->assertSame('fail', $weak->json('label'));
    }

    public function test_request_without_valid_token_is_rejected(): void
    {
        $this->trainModel();

        $this->postJson('/api/v1/predict', self::VALID)->assertUnauthorized();
        $this->predict(self::VALID, 'otro-token')->assertUnauthorized();
        $this->assertSame(0, Prediction::count());
    }

    public function test_empty_configured_token_never_authorizes(): void
    {
        config(['prediction.token' => '']);

        $this->postJson('/api/v1/predict', self::VALID)->assertUnauthorized();
    }

    public function test_out_of_range_values_are_rejected(): void
    {
        $this->trainModel();

        $this->predict([
            'study_time' => 5, 'failures' => 5, 'absences' => 94, 'grade_1' => 21, 'grade_2' => -1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['study_time', 'failures', 'absences', 'grade_1', 'grade_2']);

        $this->predict([])->assertUnprocessable()
            ->assertJsonValidationErrors(['study_time', 'failures', 'absences', 'grade_1', 'grade_2']);

        $this->assertSame(0, Prediction::count());
    }

    public function test_boundary_values_are_accepted(): void
    {
        $this->trainModel();

        $this->predict(['study_time' => 1, 'failures' => 0, 'absences' => 0, 'grade_1' => 0, 'grade_2' => 0])->assertOk();
        $this->predict(['study_time' => 4, 'failures' => 4, 'absences' => 93, 'grade_1' => 20, 'grade_2' => 20])->assertOk();
    }

    public function test_forced_failure_returns_503_without_predicting(): void
    {
        $this->trainModel();
        config(['prediction.force_fail' => true]);

        $this->predict(self::VALID)->assertStatus(503)->assertJsonStructure(['message']);
        $this->assertSame(0, Prediction::count());
    }

    public function test_missing_active_model_returns_503_and_records_the_error(): void
    {
        $this->predict(self::VALID)->assertStatus(503);

        $this->assertDatabaseHas('predictions', ['status' => 'error', 'predicted_label' => null]);
    }

    public function test_web_form_requires_login_and_shows_the_result(): void
    {
        $this->get('/predictions')->assertRedirect('/login');

        $this->trainModel();
        $this->actingAs(User::factory()->create());

        $this->get('/predictions')->assertOk()->assertSee('Predecir');

        $this->post('/predictions', self::VALID)
            ->assertOk()
            ->assertSeeText('Probabilidad de esta clasificación');
        $this->assertSame(1, Prediction::where('status', 'ok')->count());
    }

    public function test_web_form_validates_input(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/predictions', ['study_time' => 9] + self::VALID)->assertSessionHasErrors('study_time');
    }
}
