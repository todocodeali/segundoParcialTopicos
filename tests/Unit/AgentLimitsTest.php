<?php

namespace Tests\Unit;

use App\Exceptions\ToolLimitExceeded;
use App\Services\Agent\AgentLimits;
use Tests\TestCase;

class AgentLimitsTest extends TestCase
{
    public function test_allows_calls_up_to_the_limit_then_throws(): void
    {
        $limits = new AgentLimits(3);

        $this->assertSame(1, $limits->consume());
        $this->assertSame(2, $limits->consume());
        $this->assertSame(3, $limits->consume());

        $this->expectException(ToolLimitExceeded::class);
        $limits->consume();
    }

    public function test_count_does_not_grow_past_the_limit(): void
    {
        $limits = new AgentLimits(1);
        $limits->consume();

        try {
            $limits->consume();
        } catch (ToolLimitExceeded $e) {
            $this->assertSame(1, $e->max);
        }

        $this->assertSame(1, $limits->count());
    }

    public function test_default_limit_comes_from_configuration(): void
    {
        config(['agent.max_tool_calls' => 2]);

        $limits = new AgentLimits;

        $this->assertSame(2, $limits->max());
    }

    public function test_exception_message_mentions_the_limit(): void
    {
        $this->assertStringContainsString('3', (new ToolLimitExceeded(3))->getMessage());
    }
}
