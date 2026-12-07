<?php

namespace Tests\Unit;

use App\Support\ChatText;
use PHPUnit\Framework\TestCase;

class ChatTextTest extends TestCase
{
    public function test_escapes_html_from_the_model(): void
    {
        $html = (string) ChatText::render('<script>alert(1)</script> hola');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_renders_bold_and_paragraphs(): void
    {
        $html = (string) ChatText::render("Hola **mundo**\n\nSegundo párrafo");

        $this->assertStringContainsString('<strong>mundo</strong>', $html);
        $this->assertSame(2, substr_count($html, '<p>'));
    }

    public function test_renders_ordered_and_unordered_lists(): void
    {
        $ol = (string) ChatText::render("1. Uno\n2. Dos");
        $ul = (string) ChatText::render("- A\n- B");

        $this->assertStringContainsString('<ol>', $ol);
        $this->assertSame(2, substr_count($ol, '<li>'));
        $this->assertStringContainsString('<ul>', $ul);
    }

    public function test_ordered_list_keeps_its_start_number(): void
    {
        $html = (string) ChatText::render("3. Tres\n4. Cuatro");

        $this->assertStringContainsString('<ol start="3">', $html);
    }
}
