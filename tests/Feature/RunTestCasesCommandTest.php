<?php

namespace Tests\Feature;

use App\Models\AgentRun;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Database\Seeders\DocumentSeeder;
use Database\Seeders\TestCaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesLlm;
use Tests\TestCase;

class RunTestCasesCommandTest extends TestCase
{
    use FakesLlm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureLlm();
        $this->seed([DocumentSeeder::class, TestCaseSeeder::class]);
    }

    public function test_fails_clearly_without_a_student_user(): void
    {
        $this->artisan('agent:test-cases')->expectsOutputToContain('No hay un usuario estudiante')->assertExitCode(1);
    }

    public function test_runs_a_case_stores_the_observation_and_exports_evidence(): void
    {
        User::factory()->create();
        Http::fake(['llm.test/*' => Http::sequence()->push($this->routerReply('out_of_scope'))]);
        $export = sys_get_temp_dir().DIRECTORY_SEPARATOR.'evidencia-'.uniqid().'.json';

        $this->artisan('agent:test-cases', ['--only' => 'TC-04', '--export' => $export])->assertExitCode(0);

        $case = TestCaseModel::where('code', 'TC-04')->firstOrFail();
        $this->assertTrue($case->passed);
        $this->assertNotNull($case->executed_at);
        $this->assertNotEmpty($case->observed_result);
        $this->assertSame($case->agent_run_id, AgentRun::firstOrFail()->id);
        $this->assertNull(TestCaseModel::where('code', 'TC-01')->value('passed'), 'Solo debe ejecutar el caso pedido.');

        $evidence = json_decode(file_get_contents($export), true);
        @unlink($export);
        $this->assertSame('TC-04', $evidence['cases'][0]['code']);
        $this->assertTrue($evidence['cases'][0]['passed']);
        $this->assertNotEmpty($evidence['cases'][0]['steps']);
    }

    public function test_a_case_that_does_not_meet_its_criteria_is_marked_failed(): void
    {
        User::factory()->create();
        // TC-04 espera out_of_scope, pero el router decide regulation_query y el especialista no encuentra nada útil.
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->routerReply('regulation_query'))
            ->push($this->completion(json_encode(['query' => 'películas']))),
        ]);

        $this->artisan('agent:test-cases', ['--only' => 'TC-04'])->assertExitCode(1);

        $this->assertFalse(TestCaseModel::where('code', 'TC-04')->firstOrFail()->passed);
    }
}
