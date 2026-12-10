<?php

namespace Witify\Devops\ValueObjects;

/**
 * An outside service the deployment may be connected to, and whether its
 * configuration is filled. Never a value: no key, no DSN, no address.
 */
final class IntegrationData
{
    public string $key;

    public string $label;

    public bool $configured;

    /** The variables or the setting that configure it, shown as a hint. */
    public ?string $hint;

    public function __construct(string $key, string $label, bool $configured, ?string $hint = null)
    {
        $this->key = $key;
        $this->label = $label;
        $this->configured = $configured;
        $this->hint = $hint;
    }

    /**
     * @return array{key: string, label: string, configured: bool, hint: ?string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'configured' => $this->configured,
            'hint' => $this->hint,
        ];
    }
}
