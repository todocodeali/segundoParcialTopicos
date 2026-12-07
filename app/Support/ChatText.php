<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Convierte la respuesta del agente (texto con un Markdown muy simple) en HTML seguro para el chat:
 * párrafos, listas numeradas o con viñetas, títulos, **negrita**, *cursiva* y `código`.
 * Todo el texto se escapa primero: el HTML que escriba el modelo nunca llega al navegador.
 */
class ChatText
{
    public static function render(string $text): HtmlString
    {
        $html = '';
        $paragraph = [];
        $list = null; // ['tag' => 'ol'|'ul', 'start' => int, 'items' => list<string>]

        $flushParagraph = function () use (&$html, &$paragraph) {
            if ($paragraph !== []) {
                $html .= '<p>'.implode('<br>', $paragraph).'</p>';
                $paragraph = [];
            }
        };
        $closeList = function () use (&$html, &$list) {
            if ($list !== null) {
                $start = $list['tag'] === 'ol' && $list['start'] !== 1 ? ' start="'.$list['start'].'"' : '';
                $html .= "<{$list['tag']}{$start}>".implode('', array_map(fn ($i) => "<li>{$i}</li>", $list['items']))."</{$list['tag']}>";
                $list = null;
            }
        };

        foreach (preg_split('/\R/u', trim($text)) as $line) {
            $line = rtrim($line);

            if (trim($line) === '') {
                $flushParagraph();
                $closeList();

                continue;
            }
            if (preg_match('/^\s*[-_*]{3,}\s*$/', $line)) {
                continue; // separadores ---
            }
            if (preg_match('/^#{1,6}\s+(.*)$/u', $line, $m)) {
                $flushParagraph();
                $closeList();
                $html .= '<h4>'.self::inline($m[1]).'</h4>';

                continue;
            }
            if (preg_match('/^\s*(\d+)[.)]\s+(.*)$/u', $line, $m)) {
                $flushParagraph();
                if ($list === null || $list['tag'] !== 'ol') {
                    $closeList();
                    $list = ['tag' => 'ol', 'start' => (int) $m[1], 'items' => []];
                }
                $list['items'][] = self::inline($m[2]);

                continue;
            }
            if (preg_match('/^\s*[-*•]\s+(.*)$/u', $line, $m)) {
                $flushParagraph();
                if ($list === null || $list['tag'] !== 'ul') {
                    $closeList();
                    $list = ['tag' => 'ul', 'start' => 1, 'items' => []];
                }
                $list['items'][] = self::inline($m[1]);

                continue;
            }
            // Línea con sangría dentro de una lista: continúa el elemento anterior.
            if ($list !== null && preg_match('/^\s+\S/u', $line)) {
                $last = array_key_last($list['items']);
                $list['items'][$last] .= '<br>'.self::inline(trim($line));

                continue;
            }

            $closeList();
            $paragraph[] = self::inline(trim($line));
        }
        $flushParagraph();
        $closeList();

        return new HtmlString($html);
    }

    private static function inline(string $text): string
    {
        $text = e($text);
        $text = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<![\w*])\*(?!\s)([^*]+?)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $text);

        return preg_replace('/`([^`]+)`/u', '<code>$1</code>', $text);
    }
}
