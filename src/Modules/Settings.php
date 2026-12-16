<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Modules;

use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Internal\ModuleContext;
use FullStackStudio\Content\Tags;

/**
 * The dynamic settings of the site (`$client->settings`): key = value settings that the builder defines (in code, see `define()`) and
 * the customer fills in in the portal (API keys, texts, opening hours, links). No module and no scope: any server token of the project
 * reads them (a publishable token only reads the fields marked `public`).
 *
 * The effective value of a key is the value the customer set, else the default of the definition, else null. A required key without
 * an effective value is `missing()`.
 *
 * Secrets: a server token reads secret values in plain text. Keep them on the server (never in a view, a log or a response to the
 * browser). The answer is cached (tag `content:settings`, cleared by the webhook event `settings.updated`), but never in readable
 * form: the cache item is sealed with AES-256-GCM under a key derived from the token, so a cache file is useless without it.
 *
 * Outage: every successful read also stores a second sealed copy (own cache key and tag, 30 days; the `settings.updated` event does not
 * clear it). When the Hub does not answer (network error, timeout, 5xx) or has no settings route (404), that last known copy is
 * returned instead of an error (one log line per five minutes, with the error code only); without a copy the settings are empty.
 * 401, 403 and 429 still throw.
 *
 * Call options as everywhere: `cache => false` (skip the cache and the in-process memo), `ttl`, `timeoutMs`.
 */
final class Settings
{
    /** How long one client instance keeps the answer in memory (a long running worker must not hold it forever). */
    private const MEMO_SECONDS = 10;

    private const CIPHER = 'aes-256-gcm';

    private const SEAL_PREFIX = 'v1.';

    private const SEAL_AAD = 'fsc:settings-cache:v1';

    /** The sealed last-known-good copy lives under its own tag, so the `settings.updated` webhook (tag `content:settings`) never clears it. */
    private const COPY_TAG = 'content:settings-copy';

    private const COPY_TTL = 2_592_000; // 30 days

    /** At most one log line per this many seconds while the Hub is down. */
    private const LOG_WINDOW = 300;

    /** Day keys of the `hours` type, in display order. */
    private const DAYS = ['mo', 'tu', 'we', 'th', 'fr', 'sa', 'su'];

    private const DAY_NAMES = [
        'nl' => ['mo' => 'Maandag', 'tu' => 'Dinsdag', 'we' => 'Woensdag', 'th' => 'Donderdag', 'fr' => 'Vrijdag', 'sa' => 'Zaterdag', 'su' => 'Zondag'],
        'en' => ['mo' => 'Monday', 'tu' => 'Tuesday', 'we' => 'Wednesday', 'th' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'su' => 'Sunday'],
    ];

    private const CLOSED = ['nl' => 'gesloten', 'en' => 'closed'];

    /** @var array{settings: array<string, mixed>, missing: list<string>}|null */
    private ?array $memo = null;

    private int $memoAt = 0;

    /** Set by `fetch()` when it answered from the last-known-good copy (that answer must not be cached as a fresh one). */
    private bool $fellBack = false;

    private static int $lastLoggedAt = 0;

    public function __construct(private readonly ModuleContext $ctx)
    {
    }

    /**
     * All effective values, key => value (null where there is none). With a publishable token only the public fields.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function all(array $options = []): array
    {
        return $this->load($options)['settings'];
    }

    /**
     * Values and missing keys from one answer (one request at most): `{settings: key => value, missing: list<key>}`.
     *
     * @param array<string, mixed> $options
     * @return array{settings: array<string, mixed>, missing: list<string>}
     */
    public function snapshot(array $options = []): array
    {
        return $this->load($options);
    }

    /**
     * One effective value. A key that is unknown, not set and without default (the Hub answers null) gives `$default`; `false`, `0` and
     * `''` are real values and come back as they are.
     *
     * @param array<string, mixed> $options
     */
    public function get(string $key, mixed $default = null, array $options = []): mixed
    {
        return $this->all($options)[$key] ?? $default;
    }

    /**
     * Is there an effective value for this key (a value that is not null)?
     *
     * @param array<string, mixed> $options
     */
    public function has(string $key, array $options = []): bool
    {
        return ($this->all($options)[$key] ?? null) !== null;
    }

    /**
     * The required keys that have no effective value yet (the customer still has to fill them in). With a publishable token only over
     * the public fields.
     *
     * @param array<string, mixed> $options
     * @return list<string>
     */
    public function missing(array $options = []): array
    {
        return $this->load($options)['missing'];
    }

    /**
     * Synchronises the definitions of the site (server token with the scope `settings:define`): `PUT /api/v1/settings/definitions`.
     * Additive: a definition that is not in the list stays, unless `$prune` (then it goes, with its value). The whole call is atomic.
     * Changing a definition touches the stored value as little as possible; what got cleared is in `cleared`. Values are never part of
     * this call (only `default`).
     *
     * `wouldClear` lists the keys whose filled-in value would disappear (type, secret, options, maxLength or min/max changed, or a
     * pruned definition that has a value). Unless `$dryRun` or `$allowClear`, the Hub then refuses with 409 `would_clear` and writes
     * nothing: this method throws a `ContentException` with `errorCode()` `would_clear` and the keys in `keys()` and in the message.
     * `allowClear` is only sent when true.
     *
     * Each definition: `key` (`^[a-z][a-z0-9_]{0,63}$`, not `constructor` or `prototype`), `title`, `type` (text, textarea, number,
     * boolean, select, date, time, url, email, phone, color, hours) and optionally `description`, `config`, `required`, `default`,
     * `group`, `sortOrder`, `secret`, `public`.
     *
     * @param list<array<string, mixed>> $definitions
     * @param array<string, mixed> $options
     * @return array{created: list<string>, updated: list<string>, unchanged: list<string>, deleted: list<string>, cleared: list<string>, wouldClear: list<string>, dryRun: bool}
     */
    public function define(array $definitions, bool $prune = false, bool $dryRun = false, array $options = [], bool $allowClear = false): array
    {
        $body = [
            'definitions' => array_values($definitions),
            'prune' => $prune,
            'dryRun' => $dryRun,
        ];

        if ($allowClear) {
            $body['allowClear'] = true;
        }

        try {
            $data = $this->ctx->write('PUT', '/settings/definitions', $body, $options);
        } catch (ContentException $e) {
            if ($e->status() === 409 && $e->errorCode() === 'would_clear') {
                $keys = $e->keys();
                $message = $keys === []
                    ? $e->getMessage()
                    : rtrim($e->getMessage(), '. ') . '. The filled-in value of these settings would be lost: ' . implode(', ', $keys) . '. Pass allowClear to confirm.';

                throw new ContentException(409, 'would_clear', $message, $e->requestId(), null, $e, $keys);
            }

            throw $e;
        }

        $data = is_array($data) ? $data : [];
        $keys = static fn (mixed $list): array => is_array($list) ? array_values(array_filter($list, 'is_string')) : [];

        if (!$dryRun) {
            $this->forget();
        }

        return [
            'created' => $keys($data['created'] ?? []),
            'updated' => $keys($data['updated'] ?? []),
            'unchanged' => $keys($data['unchanged'] ?? []),
            'deleted' => $keys($data['deleted'] ?? []),
            'cleared' => $keys($data['cleared'] ?? []),
            'wouldClear' => $keys($data['wouldClear'] ?? []),
            'dryRun' => (bool) ($data['dryRun'] ?? $dryRun),
        ];
    }

    /** Drops the in-process memo (the webhook receiver and `define()` call this). The shared cache is cleared by its tag. */
    public function forget(): void
    {
        $this->memo = null;
        $this->memoAt = 0;
        $this->ctx->cache()?->invalidateTags([Tags::SETTINGS]);
    }

    /** Drops only the in-process memo. The webhook receiver clears the tag itself. @internal */
    public function forgetMemo(): void
    {
        $this->memo = null;
        $this->memoAt = 0;
    }

    /**
     * Opening hours as display lines, one per day in the order Monday to Sunday: `Maandag 09:00 - 17:00, 18:00 - 21:00`, `Zondag gesloten`
     * (`$locale` `nl`, the default) or `Monday 09:00 - 17:00`, `Sunday closed` (`en`). Input is the value of a `hours` setting:
     * `{ "mo": [{ "from": "09:00", "to": "17:00" }], ..., "su": [] }`. A day that is missing or empty is closed. Anything that is not
     * that shape (not an array, no day key, a block that is not `HH:MM` to `HH:MM`) gives an empty list.
     *
     * @param array<string, mixed> $hours
     * @return list<string>
     */
    public static function hoursLines(array $hours, string $locale = 'nl'): array
    {
        $language = strtolower(substr($locale, 0, 2)) === 'en' ? 'en' : 'nl';

        if (array_intersect(array_keys($hours), self::DAYS) === []) {
            return [];
        }

        $lines = [];

        foreach (self::DAYS as $day) {
            $blocks = $hours[$day] ?? [];

            if (!is_array($blocks) || ($blocks !== [] && !array_is_list($blocks))) {
                return [];
            }

            $parts = [];

            foreach ($blocks as $block) {
                $from = is_array($block) ? ($block['from'] ?? null) : null;
                $to = is_array($block) ? ($block['to'] ?? null) : null;

                if (!is_string($from) || !is_string($to) || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $from) !== 1 || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $to) !== 1) {
                    return [];
                }

                $parts[] = $from . ' - ' . $to;
            }

            $lines[] = self::DAY_NAMES[$language][$day] . ' ' . ($parts === [] ? self::CLOSED[$language] : implode(', ', $parts));
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $options
     * @return array{settings: array<string, mixed>, missing: list<string>}
     */
    private function load(array $options): array
    {
        $cacheable = ($options['cache'] ?? true) !== false;

        if ($cacheable && $this->memo !== null && time() - $this->memoAt < self::MEMO_SECONDS) {
            return $this->memo;
        }

        $cache = $this->ctx->cache();

        if (!$cacheable || $cache === null) {
            $data = $this->fetch($options);
        } else {
            $key = 'settings:' . $this->ctx->cacheFingerprint();
            $ttl = (int) ($options['ttl'] ?? $this->ctx->cacheTtl());
            $fresh = null;
            $compute = function () use (&$fresh, $options): string {
                $fresh = $this->fetch($options);

                if ($this->fellBack) {
                    // An answer from the last-known-good copy is not a fresh one: never store it under the TTL item.
                    throw new \RuntimeException('settings: served from the fallback copy');
                }

                return $this->seal($fresh);
            };
            $remember = function () use ($cache, $key, $ttl, $compute): mixed {
                try {
                    return $cache->remember($key, [Tags::SETTINGS], $ttl, $compute);
                } catch (\RuntimeException $e) {
                    if ($this->fellBack && !$e instanceof ContentException) {
                        return null;
                    }

                    throw $e;
                }
            };
            $sealed = $remember();
            $data = $fresh ?? (is_string($sealed) ? $this->open($sealed) : null);

            if ($data === null) {
                // An item that cannot be opened (written under another token, or damaged): a miss. Clear the tag so the new item replaces it.
                $cache->invalidateTags([Tags::SETTINGS]);
                $remember();
                $data = $fresh ?? ['settings' => [], 'missing' => []];
            }
        }

        if ($cacheable) {
            $this->memo = $data;
            $this->memoAt = time();
        }

        return $data;
    }

    /**
     * Always without the shared cache: the answer holds decrypted secrets. {@see load()} caches it sealed.
     *
     * @param array<string, mixed> $options
     * @return array{settings: array<string, mixed>, missing: list<string>}
     */
    private function fetch(array $options): array
    {
        $this->fellBack = false;
        // `cache => false` is a deliberate live read (fsc:doctor): it neither reads nor writes the copy, and an outage still throws.
        $useCopy = ($options['cache'] ?? true) !== false;

        try {
            $data = $this->ctx->execute(['path' => '/settings', 'options' => [...$options, 'cache' => false]])->data;
        } catch (ContentException $e) {
            // The Hub is down or has no settings route yet (404): the last known answer, else no settings, so a site never breaks on its
            // settings. Any other failure (token, scope, rate limit) still throws, like every other read of the SDK.
            if ($e->status() === 404 && !$useCopy) {
                return ['settings' => [], 'missing' => []];
            }

            if ($useCopy && ($e->status() === 404 || $e->status() === 0 || $e->status() >= 500 || in_array($e->errorCode(), ['network_error', 'timeout'], true))) {
                return $this->fallback($e);
            }

            throw $e;
        }

        $data = is_array($data) ? $data : [];
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $missing = is_array($data['missing'] ?? null) ? array_values(array_filter($data['missing'], 'is_string')) : [];
        $result = ['settings' => $settings, 'missing' => $missing];

        if ($useCopy) {
            $this->storeCopy($result);
        }

        return $result;
    }

    /**
     * The sealed last-known-good copy (30 days), or empty settings without one. Logs one line per window with the error code only.
     *
     * @return array{settings: array<string, mixed>, missing: list<string>}
     */
    private function fallback(ContentException $e): array
    {
        $this->fellBack = true;
        $copy = $this->readCopy();

        if ($e->status() !== 404) {
            $this->logOutage($e->errorCode(), $copy !== null);
        }

        return $copy ?? ['settings' => [], 'missing' => []];
    }

    /** @return array{settings: array<string, mixed>, missing: list<string>}|null */
    private function readCopy(): ?array
    {
        $cache = $this->ctx->cache();

        if ($cache === null) {
            return null;
        }

        try {
            // `remember()` stores what the callback returns; throwing from it keeps a miss from storing anything.
            $sealed = $cache->remember($this->copyKey(), [self::COPY_TAG], self::COPY_TTL, static function (): never {
                throw new \LogicException('no copy');
            });
        } catch (\Throwable) {
            return null;
        }

        return is_string($sealed) ? $this->open($sealed) : null;
    }

    /** @param array{settings: array<string, mixed>, missing: list<string>} $data */
    private function storeCopy(array $data): void
    {
        $cache = $this->ctx->cache();

        if ($cache === null) {
            return;
        }

        try {
            $sealed = $this->seal($data);
            // The cache has no plain "put": bumping the copy's own tag makes the next `remember()` store the new item.
            $cache->invalidateTags([self::COPY_TAG]);
            $cache->remember($this->copyKey(), [self::COPY_TAG], self::COPY_TTL, static fn (): string => $sealed);
        } catch (\Throwable) {
            // A copy that cannot be stored only means there is no fallback; the fresh answer is still good.
        }
    }

    private function copyKey(): string
    {
        return 'settings-copy:' . $this->ctx->cacheFingerprint();
    }

    /** One `error_log` line per window (a cache marker; per process without a cache): the error code only, never a value. */
    private function logOutage(string $code, bool $hadCopy): void
    {
        $due = false;
        $cache = $this->ctx->cache();

        if ($cache !== null) {
            try {
                $cache->remember('settings-copy-log:' . $this->ctx->cacheFingerprint(), [self::COPY_TAG], self::LOG_WINDOW, static function () use (&$due): int {
                    $due = true;

                    return time();
                });
            } catch (\Throwable) {
                $due = true;
            }
        } elseif (time() - self::$lastLoggedAt >= self::LOG_WINDOW) {
            self::$lastLoggedAt = time();
            $due = true;
        }

        if ($due) {
            error_log('[fullstackstudio/content] Site settings: FullStack Hub not available (' . $code . '); ' . ($hadCopy ? 'using the last known copy.' : 'no copy, using empty settings.'));
        }
    }

    /** @param array{settings: array<string, mixed>, missing: list<string>} $data */
    private function seal(array $data): string
    {
        $plain = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->ctx->secretCacheKey(), OPENSSL_RAW_DATA, $iv, $tag, self::SEAL_AAD, 16);

        if ($cipher === false) {
            // Never fall back to storing it readable: a cache item that cannot be sealed is an unusable one (opens as a miss).
            return self::SEAL_PREFIX . 'unsealed';
        }

        return self::SEAL_PREFIX . rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
    }

    /** @return array{settings: array<string, mixed>, missing: list<string>}|null null = not ours, damaged or sealed under another token */
    private function open(string $sealed): ?array
    {
        if (!str_starts_with($sealed, self::SEAL_PREFIX)) {
            return null;
        }

        $raw = base64_decode(strtr(substr($sealed, strlen(self::SEAL_PREFIX)), '-_', '+/'), true);

        if ($raw === false || strlen($raw) < 12 + 16 + 2) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->ctx->secretCacheKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), self::SEAL_AAD);
        $data = $plain === false ? null : json_decode($plain, true);

        if (!is_array($data) || !is_array($data['settings'] ?? null) || !is_array($data['missing'] ?? null)) {
            return null;
        }

        return ['settings' => $data['settings'], 'missing' => array_values(array_filter($data['missing'], 'is_string'))];
    }
}
