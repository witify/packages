<?php

namespace Witify\Devops\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Witify\Devops\Actions\SendSentryTestEventAction;

class SentryTestController
{
    /**
     * The id of the event Sentry accepted. Flashed only for a sent event: a console view published before the
     * outcome existed reads this key alone, and shows « sent » as soon as it is there.
     */
    public const FLASH_KEY = 'devops.sentry_test_event_id';

    /** What became of the event: an outcome of ValueObjects\SentryTestResultData. */
    public const FLASH_OUTCOME = 'devops.sentry_test_outcome';

    public static function isAvailable(): bool
    {
        return SendSentryTestEventAction::isAvailable();
    }

    public function __invoke(SendSentryTestEventAction $sendSentryTestEventAction): RedirectResponse
    {
        abort_unless(self::isAvailable(), 404);

        $result = $sendSentryTestEventAction->handle();

        $redirect = redirect()
            ->route('devops.console')
            ->with(self::FLASH_OUTCOME, $result->outcome);

        return $result->wasSent() ? $redirect->with(self::FLASH_KEY, (string) $result->eventId) : $redirect;
    }
}
