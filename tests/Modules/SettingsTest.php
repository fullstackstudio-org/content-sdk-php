<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Modules;

use FullStackStudio\Content\Cache\Store;
use FullStackStudio\Content\Cache\VersionedTagCache;
use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Http\TransportException;
use FullStackStudio\Content\Modules\Settings;
use FullStackStudio\Content\Tags;
use FullStackStudio\Content\Tests\Support\FakeTransport;
use FullStackStudio\Content\Tests\Support\ModuleTestCase;

final class SettingsTest extends ModuleTestCase
{
    private const SECRET = 'sk_live_SUPERSECRETVALUE12345';

    /** @return array<string, mixed> */
    private static function answer(): array
    {
        return [
            'settings' => ['site_name' => 'Bakkerij', 'maps_key' => self::SECRET, 'show_banner' => false, 'phone' => null, 'hours' => ['mo' => [['from' => '09:00', 'to' => '17:00']]]],
            'missing' => ['phone'],
        ];
    }

    public function testGetSettingsReadsTheSettingsRoute(): void
    {
        $this->http->always(FakeTransport::json(self::answer()));

        $settings = $this->client()->getSettings();

        self::assertSame('GET', $this->http->last()->method);
        self::assertSame('/settings', $this->http->lastPath());
        self::assertSame('Bakkerij', $settings['site_name']);
        self::assertSame(self::SECRET, $settings['maps_key']);
    }

    public function testGetHasAndMissing(): void
    {
        $this->http->always(FakeTransport::json(self::answer()));
        $client = $this->client();

        self::assertSame('Bakkerij', $client->settings->get('site_name', 'x'));
        self::assertFalse($client->settings->get('show_banner', true), 'false is a real value, not "unset"');
        self::assertSame('fallback', $client->settings->get('phone', 'fallback'), 'null from the Hub gives the default');
        self::assertSame('fallback', $client->settings->get('unknown', 'fallback'));
        self::assertNull($client->settings->get('unknown'));
        self::assertTrue($client->settings->has('show_banner'));
        self::assertFalse($client->settings->has('phone'));
        self::assertFalse($client->settings->has('unknown'));
        self::assertSame(['phone'], $client->settings->missing());
        self::assertCount(1, $this->http->requests, 'one request per client instance (memo)');
    }

    public function testCacheFalseSkipsTheMemo(): void
    {
        $this->http->always(FakeTransport::json(self::answer()));
        $client = $this->client();

        $client->settings->all();
        $client->settings->all(['cache' => false]);

        self::assertCount(2, $this->http->requests);
    }

    public function testAnOldHubWithoutTheRouteGivesNoSettings(): void
    {
        $this->http->always(FakeTransport::json(['error' => ['code' => 'not_found', 'message' => 'x']], 404));
        $client = $this->client();

        $this->assertSame([], $client->getSettings());
        $this->assertSame('fallback', $client->settings->get('api_key', 'fallback'));
        $this->assertSame([], $client->settings->missing());
    }

    public function testAuthAndRateLimitFailuresStillThrow(): void
    {
        foreach ([[401, 'invalid_token'], [403, 'insufficient_scope'], [429, 'rate_limited']] as [$status, $code]) {
            $this->http->always(FakeTransport::json(['error' => ['code' => $code, 'message' => 'x']], $status));

            try {
                $this->client(self::SERVER, ['cache' => new VersionedTagCache($this->cache())])->getSettings();
                self::fail("{$status} must throw");
            } catch (ContentException $e) {
                self::assertSame($code, $e->errorCode());
            }
        }
    }

    // --- Outage: the last known copy ----------------------------------------------------------------------------------------------

    /** A first client that read the settings (so the copy exists), then the TTL item is cleared like the webhook does. */
    private function primedCache(MemoryStore $store): VersionedTagCache
    {
        $cache = new VersionedTagCache($store);
        $this->http->always(FakeTransport::json(self::answer()));
        $this->client(self::SERVER, ['cache' => $cache])->settings->all();
        $cache->invalidateTags([Tags::SETTINGS]);
        $this->http->requests = [];

        return $cache;
    }

    private ?string $previousLog = null;

    private string $logFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Outage lines go to a file of their own, so a test can read them and the test output stays clean.
        $this->logFile = sys_get_temp_dir() . '/fsc-settings-log-' . bin2hex(random_bytes(6));
        $this->previousLog = (string) ini_get('error_log');
        ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
        @unlink($this->logFile);

        parent::tearDown();
    }

    private function captureLog(): string
    {
        return $this->logFile;
    }

    public function testAServerErrorGivesTheLastKnownCopy(): void
    {
        $cache = $this->primedCache($store = $this->cache());
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));

        $settings = $this->client(self::SERVER, ['cache' => $cache])->settings->snapshot();

        self::assertCount(1, $this->http->requests);
        self::assertSame(self::SECRET, $settings['settings']['maps_key']);
        self::assertSame(['phone'], $settings['missing']);
    }

    public function testATimeoutAndANetworkErrorGiveTheCopy(): void
    {
        $cache = $this->primedCache($this->cache());
        $this->http->queue(new TransportException('slow', true), new TransportException('down'));

        self::assertSame('Bakkerij', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
        self::assertSame('Bakkerij', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
        self::assertCount(2, $this->http->requests, 'the fallback answer is never stored as a fresh item');
    }

    public function testA404GivesTheCopyToo(): void
    {
        $cache = $this->primedCache($this->cache());
        $this->http->always(FakeTransport::json(['error' => ['code' => 'not_found', 'message' => 'x']], 404));

        self::assertSame('Bakkerij', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
    }

    public function testWithoutACopyAnOutageGivesEmptySettings(): void
    {
        $this->captureLog();
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));
        $client = $this->client(self::SERVER, ['cache' => new VersionedTagCache($this->cache())]);

        self::assertSame(['settings' => [], 'missing' => []], $client->settings->snapshot());
        self::assertSame('fallback', $client->settings->get('maps_key', 'fallback'));
    }

    public function testWithoutAnyCacheAnOutageGivesEmptySettings(): void
    {
        $this->captureLog();
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 503));

        self::assertSame([], $this->client()->settings->all());
    }

    public function testTheCopyRecoversWhenTheHubIsBack(): void
    {
        $cache = $this->primedCache($this->cache());
        $this->http->queue(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));
        self::assertSame('Bakkerij', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));

        $changed = self::answer();
        $changed['settings']['site_name'] = 'Nieuw';
        $this->http->always(FakeTransport::json($changed));

        self::assertSame('Nieuw', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
        // ... and the copy follows the fresh answer
        $cache->invalidateTags([Tags::SETTINGS]);
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));
        self::assertSame('Nieuw', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
    }

    public function testTheCopySurvivesTheSettingsUpdatedEventButNotAnotherToken(): void
    {
        $cache = $this->primedCache($this->cache());
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));

        self::assertSame('Bakkerij', $this->client(self::SERVER, ['cache' => $cache])->settings->get('site_name'));
        self::assertNull($this->client('fsc_srv_tokentwo456', ['cache' => $cache])->settings->get('site_name'), 'a copy sealed under another token is none');
    }

    public function testTheCopyDoesNotHoldTheSecretReadable(): void
    {
        $store = $this->cache();
        $this->primedCache($store);

        $sealed = array_filter($store->items, static fn (mixed $value): bool => is_string($value) && str_contains($value, 'v1.'));
        self::assertCount(2, $sealed, 'the TTL item and the copy');
        $bytes = serialize($store->items);
        self::assertStringNotContainsString(self::SECRET, $bytes);
        self::assertStringNotContainsString('Bakkerij', $bytes);
        self::assertContains(2_592_000, $store->ttls, 'the copy lives 30 days');
    }

    public function testAnOutageLogsOneLinePerWindowWithTheCodeOnly(): void
    {
        $log = $this->captureLog();
        $cache = $this->primedCache($this->cache());
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));

        for ($i = 0; $i < 3; $i++) {
            $this->client(self::SERVER, ['cache' => $cache])->settings->all();
        }

        $lines = array_values(array_filter(explode("\n", (string) @file_get_contents($log))));
        self::assertCount(1, $lines);
        self::assertStringContainsString('internal_error', $lines[0]);
        self::assertStringNotContainsString(self::SECRET, $lines[0]);
        self::assertStringNotContainsString('Bakkerij', $lines[0]);
    }

    public function testCacheFalseNeverFallsBack(): void
    {
        $cache = $this->primedCache($this->cache());
        $this->http->always(FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500));

        $this->expectException(ContentException::class);
        $this->client(self::SERVER, ['cache' => $cache])->settings->all(['cache' => false]);
    }

    public function testPublishableTokenReadsToo(): void
    {
        $this->http->always(FakeTransport::json(['settings' => ['site_name' => 'Bakkerij'], 'missing' => []]));

        self::assertSame(['site_name' => 'Bakkerij'], $this->client(self::PUB)->getSettings());
    }

    public function testDefineSendsTheDefinitionsAndMapsTheAnswer(): void
    {
        $this->http->always(FakeTransport::json(['created' => ['a'], 'updated' => ['b'], 'unchanged' => ['c'], 'deleted' => [], 'cleared' => ['b'], 'dryRun' => false]));
        $definition = ['key' => 'a', 'title' => 'A', 'type' => 'text'];

        $result = $this->client()->settings->define([$definition], true);

        $this->assertRequest('PUT', '/settings/definitions', [], ['definitions' => [$definition], 'prune' => true, 'dryRun' => false]);
        self::assertSame(['created' => ['a'], 'updated' => ['b'], 'unchanged' => ['c'], 'deleted' => [], 'cleared' => ['b'], 'wouldClear' => [], 'dryRun' => false], $result);
    }

    public function testDefineDryRunAndDefaults(): void
    {
        $this->http->always(FakeTransport::json(['dryRun' => true]));

        $result = $this->client()->settings->define([], false, true);

        $this->assertRequest('PUT', '/settings/definitions', [], ['definitions' => [], 'prune' => false, 'dryRun' => true]);
        self::assertSame([], $result['created']);
        self::assertTrue($result['dryRun']);
    }

    public function testDefineSendsAllowClearOnlyWhenTrueAndMapsWouldClear(): void
    {
        $this->http->always(FakeTransport::json(['wouldClear' => ['maps_key'], 'dryRun' => true]));

        $result = $this->client()->settings->define([], false, true);
        self::assertSame(['maps_key'], $result['wouldClear']);
        self::assertArrayNotHasKey('allowClear', $this->http->lastBody());

        $this->client()->settings->define([], false, false, [], true);
        self::assertTrue($this->http->lastBody()['allowClear']);
    }

    public function testDefineWouldClearConflictBecomesAClearException(): void
    {
        $this->http->always(FakeTransport::json(['error' => ['code' => 'would_clear', 'message' => 'Definitions would clear values.', 'keys' => ['maps_key', 'hours']]], 409));

        try {
            $this->client()->settings->define([['key' => 'maps_key', 'title' => 'K', 'type' => 'text']]);
            self::fail('would_clear must throw');
        } catch (ContentException $e) {
            self::assertSame('would_clear', $e->errorCode());
            self::assertSame(409, $e->status());
            self::assertSame(['maps_key', 'hours'], $e->keys());
            self::assertStringContainsString('maps_key, hours', $e->getMessage());
        }
    }

    public function testDefineForgetsTheMemoButADryRunDoesNot(): void
    {
        $this->http->always(FakeTransport::json(self::answer()));
        $client = $this->client();
        $client->settings->all();

        $this->http->always(FakeTransport::json(['dryRun' => true]));
        $client->settings->define([], false, true);
        $this->http->always(FakeTransport::json(self::answer()));
        $client->settings->all();
        self::assertCount(2, $this->http->requests, 'dry run: define request only, memo kept');

        $this->http->always(FakeTransport::json([]));
        $client->settings->define([]);
        $this->http->always(FakeTransport::json(self::answer()));
        $client->settings->all();
        self::assertCount(4, $this->http->requests);
    }

    // --- Cache --------------------------------------------------------------------------------------------------------------------

    private function cache(): MemoryStore
    {
        return new MemoryStore();
    }

    public function testASecondClientAnswersFromTheCacheWithoutHttp(): void
    {
        $store = $this->cache();
        $cache = new VersionedTagCache($store);
        $this->http->always(FakeTransport::json(self::answer()));

        $first = $this->client(self::SERVER, ['cache' => $cache])->settings->all();
        $second = $this->client(self::SERVER, ['cache' => $cache])->settings->all();

        self::assertCount(1, $this->http->requests);
        self::assertSame($first, $second);
        self::assertSame(self::SECRET, $second['maps_key']);
    }

    public function testTheStoredItemDoesNotContainTheSecretReadable(): void
    {
        $store = $this->cache();
        $this->http->always(FakeTransport::json(self::answer()));

        $this->client(self::SERVER, ['cache' => new VersionedTagCache($store)])->settings->all();

        $bytes = serialize($store->items);
        self::assertNotSame([], $store->items);
        self::assertStringNotContainsString(self::SECRET, $bytes);
        self::assertStringNotContainsString('SUPERSECRET', $bytes);
        self::assertStringNotContainsString('Bakkerij', $bytes, 'no value at all in readable form');
        self::assertStringNotContainsString(base64_encode(self::SECRET), $bytes);
    }

    public function testAnotherTokenIsAMiss(): void
    {
        $cache = new VersionedTagCache($this->cache());
        $this->http->always(FakeTransport::json(self::answer()));

        $this->client('fsc_srv_tokenone123', ['cache' => $cache])->settings->all();
        $this->client('fsc_srv_tokentwo456', ['cache' => $cache])->settings->all();

        self::assertCount(2, $this->http->requests);
    }

    public function testAnItemSealedUnderAnotherTokenOrDamagedIsAMissAndReplaced(): void
    {
        $store = $this->cache();
        $cache = new VersionedTagCache($store);
        $this->http->always(FakeTransport::json(self::answer()));
        $this->client(self::SERVER, ['cache' => $cache])->settings->all();
        self::assertCount(1, $this->http->requests);

        // Damage every stored item: a valid cache entry whose sealed text no longer opens (a flipped byte).
        $damaged = 0;
        foreach ($store->items as $key => $value) {
            $sealed = is_string($value) ? @unserialize($value) : false;

            if (is_string($sealed) && str_starts_with($sealed, 'v1.')) {
                $store->items[$key] = serialize(substr($sealed, 0, 10) . (substr($sealed, 10, 1) === 'A' ? 'B' : 'A') . substr($sealed, 11));
                $damaged++;
            }
        }
        self::assertSame(2, $damaged, 'the TTL item and the copy');

        $settings = $this->client(self::SERVER, ['cache' => $cache])->settings->all();

        self::assertCount(2, $this->http->requests, 'fetched again');
        self::assertSame(self::SECRET, $settings['maps_key']);

        // The new item replaced the damaged one: the next client is served from the cache again.
        $this->client(self::SERVER, ['cache' => $cache])->settings->all();
        self::assertCount(2, $this->http->requests);
    }

    public function testTheSettingsUpdatedEventClearsTheCache(): void
    {
        $cache = new VersionedTagCache($this->cache());
        $this->http->always(FakeTransport::json(self::answer()));
        $this->client(self::SERVER, ['cache' => $cache])->settings->all();

        $tags = Tags::forEvent(['type' => 'settings.updated', 'data' => ['changed' => ['site_name']]]);
        self::assertSame([Tags::SETTINGS], $tags);
        $cache->invalidateTags($tags);

        $this->client(self::SERVER, ['cache' => $cache])->settings->all();

        self::assertCount(2, $this->http->requests);
    }

    public function testCacheFalseNeverReadsOrWritesTheCache(): void
    {
        $store = $this->cache();
        $this->http->always(FakeTransport::json(self::answer()));

        $this->client(self::SERVER, ['cache' => new VersionedTagCache($store)])->settings->all(['cache' => false]);

        self::assertSame([], array_filter(array_keys($store->items), static fn (string $key): bool => !str_contains($key, 'tagv')));
    }

    public function testTtlOptionIsUsed(): void
    {
        $store = $this->cache();
        $this->http->always(FakeTransport::json(self::answer()));

        $this->client(self::SERVER, ['cache' => new VersionedTagCache($store)])->settings->all(['ttl' => 42]);

        $ttls = [];
        foreach ($store->ttls as $key => $ttl) {
            if (!str_contains($key, 'tagv')) {
                $ttls[] = $ttl;
            }
        }
        self::assertEqualsCanonicalizing([42, 2_592_000], $ttls, 'the TTL item and the 30 day copy');
    }

    // --- hoursLines ---------------------------------------------------------------------------------------------------------------

    public function testHoursLinesInDutch(): void
    {
        $hours = ['mo' => [['from' => '09:00', 'to' => '17:00'], ['from' => '18:00', 'to' => '21:00']], 'tu' => [['from' => '09:00', 'to' => '17:00']], 'we' => [], 'su' => []];

        self::assertSame([
            'Maandag 09:00 - 17:00, 18:00 - 21:00',
            'Dinsdag 09:00 - 17:00',
            'Woensdag gesloten',
            'Donderdag gesloten',
            'Vrijdag gesloten',
            'Zaterdag gesloten',
            'Zondag gesloten',
        ], Settings::hoursLines($hours));
    }

    public function testHoursLinesInEnglishAndKeyOrderDoesNotMatter(): void
    {
        $lines = Settings::hoursLines(['su' => [], 'mo' => [['from' => '08:30', 'to' => '12:00']]], 'en');

        self::assertSame('Monday 08:30 - 12:00', $lines[0]);
        self::assertSame('Sunday closed', $lines[6]);
        self::assertCount(7, $lines);
        self::assertSame('Monday 08:30 - 12:00', Settings::hoursLines(['mo' => [['from' => '08:30', 'to' => '12:00']]], 'en-GB')[0]);
    }

    public function testHoursLinesOfAnUnknownShapeIsEmpty(): void
    {
        self::assertSame([], Settings::hoursLines([]));
        self::assertSame([], Settings::hoursLines(['x' => 1]));
        self::assertSame([], Settings::hoursLines(['mo' => 'open']));
        self::assertSame([], Settings::hoursLines(['mo' => [['from' => '9:00', 'to' => '17:00']]]));
        self::assertSame([], Settings::hoursLines(['mo' => [['from' => '09:00']]]));
        self::assertSame([], Settings::hoursLines(['mo' => [['from' => '09:00', 'to' => '25:00']]]));
        self::assertSame([], Settings::hoursLines(['mo' => ['09:00-17:00']]));
    }
}

/** A key-value store that exposes what is in it. */
final class MemoryStore implements Store
{
    /** @var array<string, mixed> */
    public array $items = [];

    /** @var array<string, int> */
    public array $ttls = [];

    public function get(string $key): mixed
    {
        return $this->items[$key] ?? null;
    }

    public function put(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->items[$key] = $value;
        $this->ttls[$key] = $ttlSeconds;
    }
}
