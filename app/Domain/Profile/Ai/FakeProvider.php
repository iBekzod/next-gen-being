<?php

namespace App\Domain\Profile\Ai;

/**
 * Deterministic provider for tests and local runs (no network, no cost). Queue outputs/throwables with push();
 * every input is recorded in $calls. Without a queue it understands "name: X", "role: X", "bio: X", "skill: X"
 * lines and otherwise just answers.
 */
class FakeProvider implements ProfileAiProvider
{
    /** @var list<ChatInput> */
    public array $calls = [];
    /** @var list<CvInput> */
    public array $cvCalls = [];
    /** @var list<ChatOutput|\Throwable|callable> */
    private array $queue = [];

    public function push(ChatOutput|\Throwable|callable $r): self
    {
        $this->queue[] = $r;

        return $this;
    }

    public function chat(ChatInput $input): ChatOutput
    {
        $this->calls[] = $input;
        if ($this->queue) {
            $r = array_shift($this->queue);
            if ($r instanceof \Throwable) {
                throw $r;
            }

            return is_callable($r) ? $r($input) : $r;
        }
        return $this->heuristic($input->userText);
    }

    public function analyzeCv(CvInput $input): ChatOutput
    {
        $this->cvCalls[] = $input;
        if ($this->queue) {
            $r = array_shift($this->queue);
            if ($r instanceof \Throwable) {
                throw $r;
            }

            return is_callable($r) ? $r($input) : $r;
        }

        return $this->heuristic($input->cvText);
    }

    private function heuristic(string $text): ChatOutput
    {
        $input = (object) ['userText' => $text];
        $ops = [];
        foreach (['name', 'role', 'bio', 'location'] as $s) {
            if (preg_match('/^'.$s.':\s*(.+)$/mi', $input->userText, $m)) {
                $ops[] = ['op' => 'set', 'section' => $s, 'index' => null, 'value' => trim($m[1])];
            }
        }
        if (preg_match('/^template:\s*(\S+)$/mi', $input->userText, $m)) {
            $ops[] = ['op' => 'set', 'section' => 'design', 'index' => null, 'value' => ['template' => trim($m[1])]];
        }
        if (preg_match_all('/^skill:\s*(.+)$/mi', $input->userText, $m)) {
            foreach ($m[1] as $v) {
                $ops[] = ['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => trim($v)];
            }
        }

        return new ChatOutput($ops ? 'Yangiladim.' : 'Tushundim.', ['Ko\'nikmalar qo\'shaylikmi?'], $ops, 'fake', 100, 20);
    }
}
