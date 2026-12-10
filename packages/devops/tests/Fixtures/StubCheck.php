<?php

namespace Witify\Devops\Tests\Fixtures;

use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * A check whose outcome the test chooses: `StubCheck::new()->name('Database')->outcome('failed', 'Connection refused')`.
 */
class StubCheck extends Check
{
    private string $outcome = 'ok';

    private string $message = '';

    private string $summary = '';

    public function outcome(string $outcome, string $message = '', string $summary = ''): self
    {
        $this->outcome = $outcome;
        $this->message = $message;
        $this->summary = $summary;

        return $this;
    }

    public function run(): Result
    {
        $result = Result::make();

        if ($this->summary !== '') {
            $result->shortSummary($this->summary);
        }

        switch ($this->outcome) {
            case 'failed':
                return $result->failed($this->message);
            case 'warning':
                return $result->warning($this->message);
            default:
                return $result->ok($this->message);
        }
    }
}
