<?php

namespace App\Support\Monitoring;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;
use Throwable;

/**
 * Last filter before an event leaves the application for Sentry (TASK-091).
 *
 * Only IDs identify who and where: the user by ID and the tenant by ID. The
 * request keeps method and path (with token segments redacted); body, query
 * string, headers, cookies, extra data and stack frame arguments are dropped,
 * and free text is cleaned of e-mails, phone/document numbers, tokens and the
 * SQL bindings that Laravel embeds in query exception messages.
 *
 * Referenced from config/sentry.php as static callables so the configuration
 * can still be cached.
 */
class ErrorTrackingScrubber
{
    public const REDACTED = '[redigido]';

    /**
     * Same paths redacted in the web server logs (docs/INFRASTRUCTURE.md).
     *
     * @var array<string, string>
     */
    private const SENSITIVE_PATHS = [
        '#^/convite/.*#' => '/convite/'.self::REDACTED,
        '#^/confirmar-agendamento/.*#' => '/confirmar-agendamento/'.self::REDACTED,
        '#^/(admin|painel)/password-reset/.*#' => '/$1/password-reset/'.self::REDACTED,
    ];

    /** Contexts that only describe the runtime, never the person. */
    private const ALLOWED_CONTEXTS = ['trace', 'runtime', 'os'];

    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        return self::scrubEvent($event);
    }

    public static function beforeSendTransaction(Event $event, ?EventHint $hint = null): ?Event
    {
        $event = self::scrubEvent($event);

        foreach ($event->getSpans() as $span) {
            $description = $span->getDescription();

            if ($description !== null) {
                $span->setDescription(self::scrubText(self::redactUrl($description)));
            }

            $data = [];

            // Span::setData() merges, so removed keys are overwritten with null.
            foreach ($span->getData() as $key => $value) {
                if (in_array($key, ['http.query', 'http.fragment'], true)) {
                    $data[$key] = null;

                    continue;
                }

                $data[$key] = is_string($value) ? self::scrubText(self::redactUrl($value)) : $value;
            }

            $span->setData($data);
        }

        return $event;
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): ?Breadcrumb
    {
        $message = $breadcrumb->getMessage();

        // Only numbers and flags survive in the metadata (e.g. query time).
        $metadata = array_filter(
            $breadcrumb->getMetadata(),
            fn (mixed $value): bool => is_int($value) || is_float($value) || is_bool($value),
        );

        return new Breadcrumb(
            $breadcrumb->getLevel(),
            $breadcrumb->getType(),
            $breadcrumb->getCategory(),
            $message === null ? null : self::scrubText(self::redactUrl($message)),
            $metadata,
            $breadcrumb->getTimestamp(),
        );
    }

    public static function scrubEvent(Event $event): Event
    {
        $event->setRequest(self::scrubRequest($event->getRequest()));
        $event->setUser(self::currentUser());
        $event->setExtra([]);

        $tenantId = self::currentTenantId();
        $tags = array_map(fn (string $value): string => self::scrubText($value), $event->getTags());
        unset($tags['tenant_id']);

        if ($tenantId !== null) {
            $tags['tenant_id'] = (string) $tenantId;
        }

        $event->setTags($tags);

        // Event::setContext() ignores empty arrays and offers no removal, so
        // unexpected contexts are replaced by a marker.
        foreach (array_keys($event->getContexts()) as $name) {
            if (! in_array($name, self::ALLOWED_CONTEXTS, true)) {
                $event->setContext($name, ['dados' => self::REDACTED]);
            }
        }

        $transaction = $event->getTransaction();

        if ($transaction !== null) {
            $event->setTransaction(self::scrubText(self::redactUrl($transaction)));
        }

        $message = $event->getMessageFormatted() ?? $event->getMessage();

        if ($message !== null) {
            $event->setMessage(self::scrubText($message));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrubText($exception->getValue()));

            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
                $frame->setPreContext(array_map(self::scrubText(...), $frame->getPreContext()));
                $frame->setPostContext(array_map(self::scrubText(...), $frame->getPostContext()));

                if ($frame->getContextLine() !== null) {
                    $frame->setContextLine(self::scrubText($frame->getContextLine()));
                }
            }
        }

        $event->setBreadcrumb(array_values(array_filter(array_map(
            fn (Breadcrumb $breadcrumb): ?Breadcrumb => self::beforeBreadcrumb($breadcrumb),
            $event->getBreadcrumbs(),
        ))));

        return $event;
    }

    /**
     * Keeps method and redacted URL; drops body, query, cookies, headers, env.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public static function scrubRequest(array $request): array
    {
        $clean = [];

        if (isset($request['method']) && is_string($request['method'])) {
            $clean['method'] = $request['method'];
        }

        if (isset($request['url']) && is_string($request['url'])) {
            $clean['url'] = self::redactUrl($request['url']);
        }

        return $clean;
    }

    /** Removes query string and fragment, and redacts token path segments. */
    public static function redactUrl(string $value): string
    {
        return (string) preg_replace_callback(
            '#(?<prefix>https?://[^/\s?\#]+)?(?<path>/[^\s?\#]*)(?:\?[^\s\#]*)?(?:\#\S*)?#',
            function (array $match): string {
                $path = $match['path'];

                foreach (self::SENSITIVE_PATHS as $pattern => $replacement) {
                    $path = (string) preg_replace($pattern, $replacement, $path);
                }

                return ($match['prefix'] ?? '').$path;
            },
            $value,
        );
    }

    /** Removes personal data and secrets that may leak into free text. */
    public static function scrubText(string $text): string
    {
        // Laravel's QueryException message embeds the SQL with bound values.
        $text = (string) preg_replace('/\bSQL: .*$/s', 'SQL: '.self::REDACTED.')', $text);

        // PostgreSQL DETAIL lines echo the conflicting values: Key (email)=(x).
        $text = (string) preg_replace('/\)=\(.*?\)(?=[\s.,;]|$)/s', ')=('.self::REDACTED.')', $text);

        $text = (string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[e-mail]', $text);

        $text = (string) preg_replace('/\bBearer\s+\S+/i', 'Bearer '.self::REDACTED, $text);

        // Long opaque strings mixing letters and digits: hashes, API keys,
        // signed tokens (constraint and class names have no digits).
        $text = (string) preg_replace('/\b(?=[A-Za-z0-9_\-]*\d)(?=[A-Za-z0-9_\-]*[A-Za-z])[A-Za-z0-9_\-]{32,}\b/', '[token]', $text);

        // Phones, CPF and CNPJ: runs of 8+ digits, separators allowed.
        return (string) preg_replace_callback(
            '/\+?\(?\d[\d\s().\/\-]{6,}\d/',
            function (array $match): string {
                $digits = preg_replace('/\D/', '', $match[0]);

                if (strlen((string) $digits) < 8 || preg_match('/^\d{4}-\d{2}-\d{2}/', $match[0]) === 1) {
                    return $match[0];
                }

                return '[número]';
            },
            $text,
        );
    }

    private static function currentUser(): ?UserDataBag
    {
        try {
            $guard = Auth::guard();

            // hasUser() never starts a session lookup while reporting an error.
            $id = $guard->hasUser() ? $guard->id() : null;
        } catch (Throwable) {
            $id = null;
        }

        return $id === null ? null : new UserDataBag((string) $id);
    }

    private static function currentTenantId(): ?int
    {
        try {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null && Auth::guard()->hasUser()) {
                $tenantId = Auth::guard()->user()?->getAttribute('tenant_id');
            }

            return $tenantId === null ? null : (int) $tenantId;
        } catch (Throwable) {
            return null;
        }
    }
}
