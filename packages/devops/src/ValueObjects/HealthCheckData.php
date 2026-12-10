<?php

namespace Witify\Devops\ValueObjects;

/**
 * One check of the latest health run, as the developer console shows it.
 */
final class HealthCheckData
{
    public string $name;

    public string $label;

    public string $status;

    /** The value the check read (« 42% », « 3 »), null when it only restates the status. */
    public ?string $summary;

    /** What laravel-health stored for a check that did not pass, in the language the check wrote it. */
    public ?string $message;

    /** What the failure means and what to do, when the package knows the check. */
    public ?string $hint;

    public function __construct(string $name, string $label, string $status, ?string $summary, ?string $message, ?string $hint)
    {
        $this->name = $name;
        $this->label = $label;
        $this->status = $status;
        $this->summary = $summary;
        $this->message = $message;
        $this->hint = $hint;
    }

    public function passes(): bool
    {
        return $this->status === 'ok' || $this->status === 'skipped';
    }

    /**
     * @return array{name: string, label: string, status: string, summary: ?string, message: ?string, hint: ?string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'status' => $this->status,
            'summary' => $this->summary,
            'message' => $this->message,
            'hint' => $this->hint,
        ];
    }
}
