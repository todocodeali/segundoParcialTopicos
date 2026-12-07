<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Herramienta: búsqueda de texto completo de PostgreSQL (español) sobre document_chunks.
 * `search_vector @@ websearch_to_tsquery('spanish', ...)`, ordenado por ts_rank. Sin base vectorial.
 */
class SearchDocsTool
{
    /**
     * Búsqueda como paso del agente: gasta una llamada a herramienta y queda en agent_steps.
     *
     * @return list<array{chunk_id: int, document: string, section: string, content: string, rank: float}>
     *
     * @throws \App\Exceptions\ToolLimitExceeded
     */
    public function call(AgentContext $ctx, string $query, int $limit = 3): array
    {
        $ctx->limits->consume();
        $chunks = [];

        $ctx->logger->tool('search_docs', ['query' => $query, 'limit' => $limit], function () use ($query, $limit, &$chunks) {
            $chunks = $this->search($query, $limit);

            // En el registro solo van las secciones y su puntaje, no el texto completo.
            return [
                'count' => count($chunks),
                'results' => array_map(fn (array $c) => Arr::only($c, ['chunk_id', 'document', 'section', 'rank']), $chunks),
            ];
        });

        return $chunks;
    }

    /**
     * @return list<array{chunk_id: int, document: string, section: string, content: string, rank: float}>
     */
    public function search(string $query, int $limit = 3): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $rows = DB::select(
            "SELECT dc.id AS chunk_id, d.title AS document, dc.section, dc.content, ts_rank(dc.search_vector, q) AS rank
             FROM document_chunks dc
             JOIN documents d ON d.id = dc.document_id,
                  websearch_to_tsquery('spanish', ?) q
             WHERE dc.search_vector @@ q
             ORDER BY rank DESC, dc.id
             LIMIT ?",
            [$query, $limit],
        );

        return array_map(fn ($row) => [
            'chunk_id' => (int) $row->chunk_id,
            'document' => $row->document,
            'section' => $row->section,
            'content' => $row->content,
            'rank' => round((float) $row->rank, 4),
        ], $rows);
    }
}
