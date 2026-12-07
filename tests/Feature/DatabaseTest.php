<?php

namespace Tests\Feature;

use App\Enums\AgentRoute;
use App\Enums\DataSplit;
use App\Enums\PredictionLabel;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Document;
use App\Models\MlModel;
use App\Models\Prediction;
use App\Models\Student;
use App\Models\TestCase as TestCaseModel;
use App\Models\TrainingSample;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_load_demo_data(): void
    {
        $this->seed();

        $this->assertSame(3, User::count());
        $this->assertSame(10, Student::count());
        $this->assertSame(2, Document::count());
        $this->assertSame(8, DB::table('document_chunks')->count());
        $this->assertSame(5, TestCaseModel::count());
        $this->assertSame(395, TrainingSample::count());
        $this->assertSame(316, TrainingSample::where('split', DataSplit::Train)->count());
        $this->assertTrue(User::where('email', 'admin@demo.test')->first()->role->value === 'admin');
    }

    public function test_seeding_twice_does_not_duplicate_rows(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(3, User::count());
        $this->assertSame(10, Student::count());
        $this->assertSame(395, TrainingSample::count());
        $this->assertSame(8, DB::table('document_chunks')->count());
    }

    public function test_full_text_search_ranks_recovery_exam_first(): void
    {
        $this->seed();

        $section = DB::selectOne(
            "SELECT section FROM document_chunks, websearch_to_tsquery('spanish', ?) q
             WHERE search_vector @@ q ORDER BY ts_rank(search_vector, q) DESC LIMIT 1",
            ['recuperación or materia'],
        )->section;

        $this->assertSame('Examen de recuperación', $section);
    }

    public function test_only_one_active_model_per_name(): void
    {
        MlModel::factory()->active()->create(['version' => '1.0.0']);
        MlModel::factory()->create(['version' => '1.1.0']); // inactivo: permitido

        $this->expectException(QueryException::class);
        MlModel::factory()->active()->create(['version' => '2.0.0']);
    }

    public function test_ok_prediction_requires_label_and_probability(): void
    {
        $this->expectException(QueryException::class);
        Prediction::factory()->create(['predicted_label' => null, 'probability' => null]);
    }

    public function test_failed_prediction_may_have_no_result(): void
    {
        $prediction = Prediction::factory()->failed()->create();

        $this->assertNull($prediction->fresh()->predicted_label);
    }

    public function test_check_constraints_reject_out_of_range_values(): void
    {
        $this->expectException(QueryException::class);
        TrainingSample::factory()->create(['study_time' => 5]);
    }

    public function test_agent_run_relations_and_casts(): void
    {
        $run = AgentRun::factory()->create(['route' => AgentRoute::AskInfo]);
        AgentStep::factory()->create(['agent_run_id' => $run->id, 'step_no' => 1, 'input' => ['a' => 1]]);
        Prediction::factory()->create(['agent_run_id' => $run->id]);

        $run->refresh();

        $this->assertSame(AgentRoute::AskInfo, $run->route);
        $this->assertSame(['a' => 1], $run->steps->first()->input);
        $this->assertSame(PredictionLabel::Pass, $run->predictions->first()->predicted_label);
        $this->assertSame(0, $run->tool_calls_count);
    }

    public function test_step_numbers_are_unique_per_run(): void
    {
        $run = AgentRun::factory()->create();
        AgentStep::factory()->create(['agent_run_id' => $run->id, 'step_no' => 1]);

        $this->expectException(QueryException::class);
        AgentStep::factory()->create(['agent_run_id' => $run->id, 'step_no' => 1]);
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secreto123', 'role' => 'admin']);

        $this->assertSame('student', $user->fresh()->role->value);
    }
}
