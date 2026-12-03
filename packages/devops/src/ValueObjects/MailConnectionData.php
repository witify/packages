<?php

namespace Witify\Devops\ValueObjects;

/**
 * The outcome of the last contact of MailCheck with the SMTP server. It holds
 * a reason when the login failed, with the credentials already removed, so it
 * can be kept in the cache.
 *
 * @internal
 */
final class MailConnectionData
{
    public string $checkedAt;

    public ?string $reason;

    public ?int $code;

    public function __construct(string $checkedAt, ?string $reason = null, ?int $code = null)
    {
        $this->checkedAt = $checkedAt;
        $this->reason = $reason;
        $this->code = $code;
    }

    public function failed(): bool
    {
        return $this->reason !== null;
    }

    /**
     * @param  mixed  $value  what the cache returned
     */
    public static function fromCache($value): ?self
    {
        if (! is_array($value) || ! is_string($value['checked_at'] ?? null)) {
            return null;
        }

        $reason = $value['reason'] ?? null;
        $code = $value['code'] ?? null;

        return new self(
            $value['checked_at'],
            is_string($reason) ? $reason : null,
            is_int($code) ? $code : null,
        );
    }

    /**
     * @return array{checked_at: string, reason: string|null, code: int|null}
     */
    public function toCache(): array
    {
        return [
            'checked_at' => $this->checkedAt,
            'reason' => $this->reason,
            'code' => $this->code,
        ];
    }
}
