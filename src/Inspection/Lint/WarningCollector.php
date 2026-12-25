<?php

namespace Typefoundry\Letterpress\Inspection\Lint;

/**
 * The warnings of the components while an e-mail is rendered: email_warn() in their templates.
 * The same message is counted, not repeated.
 */
final class WarningCollector
{
    /** @var array<string, EmailWarning> */
    private array $warnings = [];

    public function add(string $message, string $hint = '', string $level = EmailWarning::WARNING): void
    {
        $key = $level."\0".$message;
        $count = isset($this->warnings[$key]) ? $this->warnings[$key]->count + 1 : 1;
        $this->warnings[$key] = new EmailWarning($level, $message, $hint, $count);
    }

    /**
     * Runs the callback and forgets the warnings it adds: a render that is not kept (the count of the columns of a
     * row made by a loop).
     *
     * @template T
     *
     * @param \Closure(): T $callback
     *
     * @return T
     */
    public function quietly(\Closure $callback): mixed
    {
        $warnings = $this->warnings;
        try {
            return $callback();
        } finally {
            $this->warnings = $warnings;
        }
    }

    /**
     * @return list<EmailWarning> and the collector is empty again
     */
    public function flush(): array
    {
        $warnings = array_values($this->warnings);
        $this->warnings = [];

        return $warnings;
    }
}
