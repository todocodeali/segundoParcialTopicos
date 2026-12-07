<?php

namespace App\Services\Agent;

/**
 * Verifica la respuesta que redactó el LLM antes de enviarla:
 *  - ruta de riesgo: debe incluir el resultado REAL del modelo (la probabilidad);
 *  - toda ruta con fragmentos: debe citar una sección que de verdad se recuperó.
 * Si falta algo, lo agrega de forma determinista: el LLM redacta, pero no puede
 * cambiar ni omitir el resultado del modelo ni citar una sección inventada.
 */
class AnswerGuard
{
    /**
     * @param  list<array{document: string, section: string}>  $chunks
     * @param  array{label: string, probability: float, model_version: string}|null  $prediction
     * @return array{text: string, has_result: bool, has_citation: bool, appended: list<string>}
     */
    public function enforce(string $answer, array $chunks, ?array $prediction = null): array
    {
        $text = trim($answer);
        $appended = [];

        $hasResult = $prediction === null || $this->mentionsProbability($text, $prediction['probability']);
        if (! $hasResult) {
            $verdict = $prediction['label'] === 'pass' ? 'aprobarías' : 'estás en riesgo de reprobar';
            $text .= "\n\nResultado del modelo (versión {$prediction['model_version']}): {$verdict}, con una probabilidad de "
                .number_format($prediction['probability'] * 100, 1).' %.';
            $appended[] = 'model_result';
        }

        $hasCitation = $chunks === [] || $this->citesRetrievedSection($text, $chunks);
        if (! $hasCitation) {
            $text .= "\n\nFuente: {$chunks[0]['document']}, sección «{$chunks[0]['section']}».";
            $appended[] = 'citation';
        }

        return ['text' => $text, 'has_result' => $hasResult, 'has_citation' => $hasCitation, 'appended' => $appended];
    }

    private function mentionsProbability(string $text, float $probability): bool
    {
        if (! preg_match_all('/(\d+(?:[.,]\d+)?)\s*%/u', $text, $matches)) {
            return false;
        }

        foreach ($matches[1] as $number) {
            if (abs((float) str_replace(',', '.', $number) - $probability * 100) < 0.55) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array{section: string}>  $chunks */
    private function citesRetrievedSection(string $text, array $chunks): bool
    {
        $haystack = mb_strtolower($text);

        foreach ($chunks as $chunk) {
            if (str_contains($haystack, mb_strtolower($chunk['section']))) {
                return true;
            }
        }

        return false;
    }
}
