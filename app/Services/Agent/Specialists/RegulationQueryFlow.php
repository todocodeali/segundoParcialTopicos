<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Enums\StepPattern;
use App\Enums\StepType;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\AnswerGuard;
use App\Services\Agent\IntentDecision;
use App\Services\Agent\Tools\SearchDocsTool;
use App\Services\Llm\LlmClient;
use App\Services\Llm\Prompts;
use Illuminate\Support\Arr;

/**
 * Ruta documental (otra ruta, sin el modelo de predicción):
 *   LLM formula la consulta → SearchDocsTool → LLM redacta y cita la sección.
 * Si no hay fragmentos relevantes responde con un texto fijo en lugar de inventar.
 */
class RegulationQueryFlow implements Specialist
{
    public const MSG_NOT_FOUND = 'No encontré información sobre eso en el reglamento ni en las guías de estudio. Puedes reformular la pregunta con otras palabras, o consultarlo directamente en la coordinación de tu carrera.';

    public function __construct(
        private readonly LlmClient $llm,
        private readonly SearchDocsTool $searchTool,
        private readonly AnswerGuard $guard,
    ) {}

    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        $text = $ctx->text();

        // 1) LLM: formular la consulta de búsqueda.
        $query = $ctx->logger->llm(
            StepPattern::PromptChaining,
            'formulate_query',
            ['question' => $text],
            fn () => $this->llm->json(Prompts::regulationQuerySystem(), "Pregunta del estudiante:\n{$text}", Prompts::querySchema()),
        );

        // 2) Herramienta: buscar fragmentos.
        $chunks = $this->searchTool->call($ctx, $query->data['query']);

        if ($chunks === []) {
            $ctx->logger->record(
                StepPattern::PromptChaining,
                StepType::Decision,
                'no_results',
                ['query' => $query->data['query']],
                ['reply' => 'fixed_not_found'],
            );

            return new AgentReply(self::MSG_NOT_FOUND, AgentRoute::RegulationQuery);
        }

        // 3) LLM: redactar citando la sección, y verificarla.
        $forPrompt = array_map(fn (array $c) => Arr::only($c, ['document', 'section', 'content']), $chunks);
        $answer = $ctx->logger->llm(
            StepPattern::PromptChaining,
            'write_answer',
            ['question' => $text, 'sections' => array_column($chunks, 'section')],
            fn () => $this->llm->text(Prompts::regulationAnswerSystem(), Prompts::answerUser($text, $forPrompt)),
        );

        $checked = $this->guard->enforce($answer->content, $chunks);
        $ctx->logger->record(
            StepPattern::Validation,
            StepType::Validation,
            'verify_answer',
            ['sections' => array_column($chunks, 'section')],
            Arr::only($checked, ['has_citation', 'appended']),
        );

        return new AgentReply($checked['text'], AgentRoute::RegulationQuery);
    }
}
