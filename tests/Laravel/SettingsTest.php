<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Laravel;

use FullStackStudio\Content\Cache\ContentCache;
use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\Http\Request as HubRequest;
use FullStackStudio\Content\Http\Response as HubResponse;
use FullStackStudio\Content\Laravel\Doctor;
use FullStackStudio\Content\Laravel\Facades\Content;
use FullStackStudio\Content\Laravel\SettingsFile;
use FullStackStudio\Content\Tests\Support\FakeTransport;
use FullStackStudio\Content\Webhooks\WebhookVerifier;
use Illuminate\Support\Facades\Artisan;

/** The settings of the site in Laravel: facade, webhook, `fsc:settings sync`, the definitions file and `fsc:doctor`. */
final class SettingsTest extends LaravelTestCase
{
    private FakeTransport $http;
    private string $site;
    private string $originalBase;
    private bool $insufficientScope = false;

    /** @var array<string, mixed> */
    private array $answer = ['settings' => ['site_name' => 'Bakkerij', 'api_key' => 'sk_live_SECRET', 'phone' => null], 'missing' => ['phone']];

    /** @var array<string, mixed> */
    private array $defineAnswer = ['created' => ['site_name'], 'updated' => [], 'unchanged' => ['api_key'], 'deleted' => [], 'cleared' => [], 'dryRun' => false];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalBase = $this->app->basePath();
        $this->site = sys_get_temp_dir() . '/fsc-settings-' . bin2hex(random_bytes(6));
        mkdir($this->site, 0755, true);
        $this->app->setBasePath($this->site);

        $this->http = new FakeTransport();
        $this->http->always(FakeTransport::json([]));
        $this->http->queue(...array_fill(0, 30, fn (HubRequest $request): HubResponse => $this->hub($request)));
        $this->app->singleton(ContentClient::class, fn ($app) => new ContentClient([
            'token' => 'fsc_srv_laraveltoken',
            'baseUrl' => 'https://content.test',
            'transport' => $this->http,
            'cache' => $app->make(ContentCache::class),
        ]));
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBase);
        exec('rm -rf ' . escapeshellarg($this->site));
        parent::tearDown();
    }

    private function hub(HubRequest $request): HubResponse
    {
        $path = substr((string) parse_url($request->url, PHP_URL_PATH), strlen('/api/v1'));

        return match (true) {
            $path === '/settings' && $request->method === 'GET' => FakeTransport::json($this->answer),
            $path === '/settings/definitions' && $request->method === 'PUT' => $this->define($request),
            $path === '/project' => FakeTransport::json(['name' => 'Voorbeeld', 'defaultLocale' => 'nl', 'locales' => ['nl'], 'modules' => []]),
            default => FakeTransport::json(['error' => ['code' => 'not_found', 'message' => 'x']], 404),
        };
    }

    /** Like the Hub: a real sync that would wipe values is a 409 unless `allowClear`; a dry run never is. */
    private function define(HubRequest $request): HubResponse
    {
        if ($this->insufficientScope) {
            return FakeTransport::json(['error' => ['code' => 'insufficient_scope', 'message' => 'The token needs settings:define.']], 403);
        }

        $body = json_decode((string) $request->body, true);
        $wouldClear = $this->defineAnswer['wouldClear'] ?? [];

        if ($wouldClear !== [] && ($body['dryRun'] ?? false) !== true && ($body['allowClear'] ?? false) !== true) {
            return FakeTransport::json(['error' => ['code' => 'would_clear', 'message' => 'Definitions would clear values.', 'keys' => $wouldClear]], 409);
        }

        return FakeTransport::json([...$this->defineAnswer, 'dryRun' => ($body['dryRun'] ?? false) === true]);
    }

    /** @return list<string> */
    private function paths(): array
    {
        return array_map(static fn (HubRequest $r): string => $r->method . ' ' . substr((string) parse_url($r->url, PHP_URL_PATH), strlen('/api/v1')), $this->http->requests);
    }

    private function writeFile(array|string $content, string $name = 'content-settings.json'): string
    {
        $path = $this->site . '/' . $name;
        file_put_contents($path, is_string($content) ? $content : json_encode($content, JSON_THROW_ON_ERROR));

        return $path;
    }

    /** @return array<string, mixed> */
    private static function def(string $key = 'site_name', array $extra = []): array
    {
        return ['key' => $key, 'title' => 'Titel', 'type' => 'text', ...$extra];
    }

    // --- Facade and webhook -------------------------------------------------------------------------------------------------------

    public function testFacadeSetting(): void
    {
        self::assertSame('Bakkerij', Content::setting('site_name', 'x'));
        self::assertSame('fallback', Content::setting('phone', 'fallback'));
        self::assertNull(Content::setting('nope'));
        self::assertSame(['GET /settings'], $this->paths());
    }

    public function testFacadeSettingNeverThrows(): void
    {
        $previous = (string) ini_get('error_log');
        ini_set('error_log', sys_get_temp_dir() . '/fsc-settings-facade-' . bin2hex(random_bytes(4)));
        $this->beforeApplicationDestroyed(static fn () => ini_set('error_log', $previous));

        foreach ([[500, 'internal_error'], [403, 'insufficient_scope'], [401, 'invalid_token'], [429, 'rate_limited']] as [$status, $code]) {
            $this->http = new FakeTransport();
            $this->http->always(FakeTransport::json(['error' => ['code' => $code, 'message' => 'x']], $status));
            $this->app->forgetInstance(ContentClient::class);
            $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://content.test', 'transport' => $this->http]));

            self::assertSame('fallback', Content::setting('site_name', 'fallback'), (string) $status);
        }

        $this->http = new FakeTransport();
        $this->http->queue(new \FullStackStudio\Content\Http\TransportException('down', true));
        $this->app->forgetInstance(ContentClient::class);
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://content.test', 'transport' => $this->http]));

        self::assertSame('fallback', Content::setting('site_name', 'fallback'));
    }

    public function testTheWebhookClearsTheTagAndTheMemo(): void
    {
        self::assertSame('Bakkerij', Content::setting('site_name'));
        $this->answer['settings']['site_name'] = 'Nieuwe naam';
        self::assertSame('Bakkerij', Content::setting('site_name'), 'memo');

        $body = json_encode(['id' => 'e1', 'type' => 'settings.updated', 'createdAt' => gmdate('c'), 'projectId' => 'p', 'data' => ['changed' => ['site_name']]], JSON_THROW_ON_ERROR);
        $this->call('POST', '/content/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FSC_SIGNATURE' => WebhookVerifier::sign('fsc_whsec_testvector', $body)], $body)
            ->assertOk()
            ->assertJsonPath('revalidated', ['content:settings']);

        self::assertSame('Nieuwe naam', Content::setting('site_name'));
        self::assertSame(['GET /settings', 'GET /settings'], $this->paths());
    }

    // --- Definitions file ---------------------------------------------------------------------------------------------------------

    public function testFileValidation(): void
    {
        self::assertSame([], SettingsFile::validate(['settings' => []])['errors']);
        self::assertSame([], SettingsFile::validate(['settings' => [
            self::def('a'),
            self::def('b', ['type' => 'select', 'config' => ['options' => [['value' => 'x', 'label' => 'X']]], 'group' => 'G', 'sortOrder' => 10, 'public' => true]),
            self::def('c', ['secret' => true, 'required' => true]),
            self::def('d', ['type' => 'number', 'config' => ['min' => 0, 'max' => 5, 'integer' => true], 'default' => 3]),
            self::def('e', ['type' => 'hours']),
        ]])['errors']);
    }

    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function invalidFiles(): iterable
    {
        yield 'not an object' => [['a'], 'moet een object zijn'];
        yield 'no settings list' => [['settings' => 'x'], 'lijst'];
        yield 'bad key' => [['settings' => [['key' => 'Bad-Key', 'title' => 'T', 'type' => 'text']]], 'key'];
        yield 'key starts with digit' => [['settings' => [['key' => '1a', 'title' => 'T', 'type' => 'text']]], 'key'];
        yield 'no title' => [['settings' => [['key' => 'a', 'type' => 'text']]], 'title'];
        yield 'unknown type' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'wysiwyg']]], 'type'];
        yield 'unknown field' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'sort_order' => 1]]], 'onbekend veld "sort_order"'];
        yield 'duplicate key' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text'], ['key' => 'a', 'title' => 'U', 'type' => 'text']]], 'staat al'];
        yield 'secret number' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'number', 'secret' => true]]], 'geheim'];
        yield 'secret with default' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'secret' => true, 'default' => 'x']]], 'standaardwaarde'];
        yield 'secret and public' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'secret' => true, 'public' => true]]], 'public'];
        yield 'select without options' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'select']]], 'options'];
        yield 'select duplicate value' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'select', 'config' => ['options' => [['value' => 'x', 'label' => 'X'], ['value' => 'x', 'label' => 'Y']]]]]], 'staat er al'];
        yield 'number min above max' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'number', 'config' => ['min' => 5, 'max' => 1]]]], 'min'];
        yield 'maxLength too large' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'config' => ['maxLength' => 5000]]]], 'maxLength'];
        yield 'sortOrder out of range' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'sortOrder' => 99999]]], 'sortOrder'];
        yield 'required not a bool' => [['settings' => [['key' => 'a', 'title' => 'T', 'type' => 'text', 'required' => 'yes']]], 'required'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidFiles')]
    public function testInvalidFilesNameTheProblem(mixed $json, string $expected): void
    {
        $result = SettingsFile::validate($json);

        self::assertNotSame([], $result['errors']);
        self::assertSame([], $result['definitions']);
        self::assertStringContainsString($expected, implode("\n", $result['errors']));
    }

    public function testReservedKeysAreRefused(): void
    {
        foreach (['constructor', 'prototype'] as $key) {
            $result = SettingsFile::validate(['settings' => [self::def($key)]]);

            self::assertStringContainsString('gereserveerd', implode(' ', $result['errors']), $key);
            self::assertSame([], $result['definitions']);
        }

        self::assertNotSame([], SettingsFile::validate(['settings' => [self::def('__proto__')]])['errors']);
    }

    public function testAnEmptyConfigStaysAnObjectOnTheWire(): void
    {
        $path = $this->writeFile('{"settings":[{"key":"a","title":"T","type":"text","config":{}},{"key":"h","title":"H","type":"hours","default":{}}]}');

        $loaded = SettingsFile::load($path);

        self::assertSame([], $loaded['errors']);
        self::assertStringContainsString('"config":{}', json_encode($loaded['definitions']));
        self::assertStringContainsString('"default":{}', json_encode($loaded['definitions']));

        $this->sync();
        self::assertStringContainsString('"config":{}', (string) $this->http->last()->body);
        self::assertStringNotContainsString('"config":[]', (string) $this->http->last()->body);
    }

    public function testNumbersAbove2Pow53AreRefused(): void
    {
        $big = SettingsFile::MAX_SAFE_NUMBER + 2;

        foreach ([['default' => $big], ['config' => ['max' => $big]], ['config' => ['min' => -$big]], ['default' => 1e300]] as $extra) {
            $result = SettingsFile::validate(['settings' => [self::def('n', ['type' => 'number', ...$extra])]]);

            self::assertStringContainsString('2^53', implode(' ', $result['errors']), json_encode($extra));
        }

        self::assertSame([], SettingsFile::validate(['settings' => [self::def('n', ['type' => 'number', 'default' => SettingsFile::MAX_SAFE_NUMBER, 'config' => ['min' => 0, 'max' => 1000000]])]])['errors']);
    }

    public function testTooManyDefinitions(): void
    {
        $list = [];
        for ($i = 0; $i <= SettingsFile::MAX_DEFINITIONS; $i++) {
            $list[] = self::def('k' . $i);
        }

        self::assertStringContainsString('200', implode(' ', SettingsFile::validate(['settings' => $list])['errors']));
    }

    public function testFilePathResolution(): void
    {
        self::assertSame('/app/content-settings.json', SettingsFile::path('/app'));
        self::assertSame('/app/config/x.json', SettingsFile::path('/app/', 'config/x.json'));
        self::assertSame('/etc/x.json', SettingsFile::path('/app', '/etc/x.json'));
        self::assertSame('/app/from-config.json', SettingsFile::path('/app', null, 'from-config.json'));
        self::assertSame('/app/option.json', SettingsFile::path('/app', 'option.json', 'from-config.json'));
    }

    // --- fsc:settings sync --------------------------------------------------------------------------------------------------------

    /** @return array{0: int, 1: string} */
    private function sync(array $options = []): array
    {
        $code = Artisan::call('fsc:settings', ['action' => 'sync', '--no-interaction' => true, ...$options]);

        return [$code, Artisan::output()];
    }

    public function testSyncSendsTheDefinitionsAndPrintsPerGroup(): void
    {
        $this->writeFile(['settings' => [self::def('site_name'), self::def('api_key', ['secret' => true])]]);

        [$code, $output] = $this->sync();

        self::assertSame(0, $code);
        self::assertSame(['PUT /settings/definitions', 'PUT /settings/definitions'], $this->paths(), 'a dry run first, then the real call');
        self::assertTrue(json_decode((string) $this->http->requests[0]->body, true)['dryRun']);
        self::assertSame(['definitions' => [self::def('site_name'), self::def('api_key', ['secret' => true])], 'prune' => false, 'dryRun' => false], json_decode((string) $this->http->last()->body, true), 'no allowClear');
        self::assertStringContainsString('Aangemaakt:', $output);
        self::assertStringContainsString('site_name', $output);
        self::assertStringContainsString('Ongewijzigd:', $output);
        self::assertStringNotContainsString('Verwijderd', $output);
    }

    public function testSyncDryRun(): void
    {
        $this->writeFile(['settings' => [self::def()]]);
        $this->defineAnswer = ['created' => ['site_name'], 'updated' => [], 'unchanged' => [], 'deleted' => [], 'cleared' => [], 'dryRun' => true];

        [$code, $output] = $this->sync(['--dry-run' => true]);

        self::assertSame(0, $code);
        self::assertSame(['PUT /settings/definitions'], $this->paths(), 'a dry run is one call');
        self::assertTrue(json_decode((string) $this->http->last()->body, true)['dryRun']);
        self::assertStringContainsString('Proefrun', $output);
    }

    public function testSyncPruneSendsTheFlagAndReportsDeletedAndCleared(): void
    {
        $this->writeFile(['settings' => [self::def()]]);
        $this->defineAnswer = ['created' => [], 'updated' => ['site_name'], 'unchanged' => [], 'deleted' => ['old_one'], 'cleared' => ['site_name'], 'dryRun' => false];

        [$code, $output] = $this->sync(['--prune' => true]);

        self::assertSame(0, $code);
        self::assertTrue(json_decode((string) $this->http->last()->body, true)['prune']);
        self::assertStringContainsString('Verwijderd:', $output);
        self::assertStringContainsString('old_one', $output);
        self::assertStringContainsString('Waarde gewist:', $output);
    }

    public function testSyncPruneAsksForConfirmationWhenInteractive(): void
    {
        $this->writeFile(['settings' => [self::def()]]);

        $this->artisan('fsc:settings', ['action' => 'sync', '--prune' => true])->expectsConfirmation('Met --prune verdwijnen instellingen die niet in het bestand staan, mét hun ingevulde waarde. Doorgaan?', 'no')->assertExitCode(1);

        self::assertSame([], $this->paths());
    }

    public function testSyncPruneWithForceSkipsTheQuestion(): void
    {
        $this->writeFile(['settings' => [self::def()]]);

        $this->artisan('fsc:settings', ['action' => 'sync', '--prune' => true, '--force' => true])->assertExitCode(0);

        self::assertSame(['PUT /settings/definitions', 'PUT /settings/definitions'], $this->paths());
    }

    public function testSyncThatWouldClearValuesWritesNothingAndExitsOne(): void
    {
        $this->writeFile(['settings' => [self::def('maps_key')]]);
        $this->defineAnswer = ['created' => [], 'updated' => ['maps_key'], 'unchanged' => [], 'deleted' => [], 'cleared' => [], 'wouldClear' => ['maps_key', 'hours'], 'dryRun' => false];

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('verliest de ingevulde waarde van: maps_key, hours', $output);
        self::assertStringContainsString('--allow-clear', $output);
        self::assertSame(['PUT /settings/definitions'], $this->paths(), 'only the dry run was sent');
        self::assertTrue(json_decode((string) $this->http->last()->body, true)['dryRun']);
    }

    public function testSyncWithAllowClearSendsTheRealCallWithTheFlag(): void
    {
        $this->writeFile(['settings' => [self::def('maps_key')]]);
        $this->defineAnswer = ['created' => [], 'updated' => ['maps_key'], 'unchanged' => [], 'deleted' => [], 'cleared' => ['maps_key'], 'wouldClear' => ['maps_key'], 'dryRun' => false];

        [$code, $output] = $this->sync(['--allow-clear' => true]);

        self::assertSame(0, $code);
        $body = json_decode((string) $this->http->last()->body, true);
        self::assertTrue($body['allowClear']);
        self::assertFalse($body['dryRun']);
        self::assertStringContainsString('Waarde gewist:', $output);
    }

    public function testSyncDryRunShowsWhatWouldBeLostWithoutFailing(): void
    {
        $this->writeFile(['settings' => [self::def('maps_key')]]);
        $this->defineAnswer = ['created' => [], 'updated' => [], 'unchanged' => [], 'deleted' => [], 'cleared' => [], 'wouldClear' => ['maps_key'], 'dryRun' => true];

        [$code, $output] = $this->sync(['--dry-run' => true]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Waarde gaat verloren:', $output);
    }

    public function testSyncExplainsAMissingDefineScope(): void
    {
        $this->writeFile(['settings' => [self::def()]]);
        $this->insufficientScope = true;

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('settings:define', $output);
    }

    public function testSyncWithoutAFileSaysSoAndSucceeds(): void
    {
        [$code, $output] = $this->sync();

        self::assertSame(0, $code);
        self::assertStringContainsString('Geen content-settings.json gevonden', $output);
        self::assertSame([], $this->paths());
    }

    public function testSyncAnExplicitMissingFileFails(): void
    {
        [$code, $output] = $this->sync(['--file' => 'nope.json']);

        self::assertSame(1, $code);
        self::assertStringContainsString('Bestand niet gevonden', $output);
    }

    public function testSyncReadsTheFileOption(): void
    {
        $this->writeFile(['settings' => [self::def('only_here')]], 'custom.json');

        [$code] = $this->sync(['--file' => 'custom.json']);

        self::assertSame(0, $code);
        self::assertSame('only_here', json_decode((string) $this->http->last()->body, true)['definitions'][0]['key']);
    }

    public function testSyncReadsTheConfiguredFile(): void
    {
        $this->writeFile(['settings' => [self::def('configured')]], 'elsewhere.json');
        config(['content.settings_file' => 'elsewhere.json']);

        [$code] = $this->sync();

        self::assertSame(0, $code);
        self::assertSame('configured', json_decode((string) $this->http->last()->body, true)['definitions'][0]['key']);
    }

    public function testSyncAnInvalidFileSendsNothing(): void
    {
        $this->writeFile(['settings' => [['key' => 'Bad', 'title' => 'T', 'type' => 'text']]]);

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('niet geldig', $output);
        self::assertStringContainsString('settings[0] (Bad)', $output);
        self::assertSame([], $this->paths());
    }

    public function testSyncABrokenJsonFile(): void
    {
        $this->writeFile('{ nope');

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('Geen geldige JSON', $output);
    }

    public function testSyncWithAnUnreachableHubWarnsAndFails(): void
    {
        $this->writeFile(['settings' => [self::def()]]);
        $this->http = new FakeTransport();
        $this->http->queue(new \FullStackStudio\Content\Http\TransportException('down'));
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://content.test', 'transport' => $this->http]));
        $this->app->forgetInstance(ContentClient::class);

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('niet bereikbaar', $output);
    }

    public function testSyncAHubRefusalShowsTheMessage(): void
    {
        $this->writeFile(['settings' => [self::def()]]);
        $this->http = new FakeTransport();
        $this->http->always(FakeTransport::json(['error' => ['code' => 'invalid_request', 'message' => 'definitions[0].type is not supported']], 400));
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://content.test', 'transport' => $this->http]));
        $this->app->forgetInstance(ContentClient::class);

        [$code, $output] = $this->sync();

        self::assertSame(1, $code);
        self::assertStringContainsString('invalid_request', $output);
        self::assertStringContainsString('definitions[0].type', $output);
    }

    public function testUnknownAction(): void
    {
        self::assertSame(1, Artisan::call('fsc:settings', ['action' => 'nope']));
    }

    // --- fsc:doctor ---------------------------------------------------------------------------------------------------------------

    /**
     * @return list<array{status: string, label: string, hint: ?string}>
     */
    private function doctor(bool $online): array
    {
        return (new Doctor($this->app))->run(false, $online);
    }

    /** @param list<array{status: string, label: string, hint: ?string}> $results @return list<string> */
    private static function lines(array $results, string $status, string $part): array
    {
        return array_values(array_map(static fn (array $r): string => $r['label'], array_filter($results, static fn (array $r): bool => $r['status'] === $status && str_contains($r['label'], $part))));
    }

    public function testDoctorOfflineWithoutAFileSaysNothing(): void
    {
        $results = $this->doctor(false);

        self::assertSame([], self::lines($results, Doctor::OK, 'content-settings.json'));
        self::assertSame([], self::lines($results, Doctor::FAIL, 'content-settings.json'));
    }

    public function testDoctorOfflineValidFile(): void
    {
        $this->writeFile(['settings' => [self::def('a'), self::def('b')]]);

        self::assertSame(['content-settings.json is geldig (2 instellingen)'], self::lines($this->doctor(false), Doctor::OK, 'content-settings.json'));
    }

    public function testDoctorOfflineInvalidFileIsAFailure(): void
    {
        $this->writeFile(['settings' => [['key' => 'Bad', 'title' => 'T', 'type' => 'text']]]);

        self::assertSame(['content-settings.json is niet geldig'], self::lines($this->doctor(false), Doctor::FAIL, 'content-settings.json'));
        self::assertSame([], $this->paths(), 'offline never calls the Hub');

        $this->writeFile('{ nope');
        self::assertCount(1, self::lines($this->doctor(false), Doctor::FAIL, 'content-settings.json'));
    }

    public function testDoctorOnlineWarnsPerMissingRequiredSetting(): void
    {
        $this->answer = ['settings' => ['site_name' => 'x', 'phone' => null, 'maps_key' => null], 'missing' => ['phone', 'maps_key']];

        $results = $this->doctor(true);

        self::assertSame(['Verplichte instelling phone is nog leeg', 'Verplichte instelling maps_key is nog leeg'], self::lines($results, Doctor::WARN, 'Verplichte instelling'));
    }

    public function testDoctorOnlineWarnsForKeysTheHubDoesNotKnow(): void
    {
        $this->writeFile(['settings' => [self::def('site_name'), self::def('brand_new'), self::def('also_new')]]);
        $this->answer = ['settings' => ['site_name' => 'x'], 'missing' => []];

        $results = $this->doctor(true);

        $lines = self::lines($results, Doctor::WARN, 'nog niet kent');
        self::assertCount(1, $lines);
        self::assertStringContainsString('brand_new, also_new', $lines[0]);
        self::assertSame([], self::lines($results, Doctor::WARN, 'Verplichte instelling'));
    }

    public function testDoctorOnlineAllInSync(): void
    {
        $this->writeFile(['settings' => [self::def('site_name')]]);
        $this->answer = ['settings' => ['site_name' => 'x'], 'missing' => []];

        $results = $this->doctor(true);

        self::assertSame(['Alle instellingen uit content-settings.json staan in de Hub'], self::lines($results, Doctor::OK, 'Alle instellingen'));
    }

    public function testDoctorOnlineWarnsWhenTheTokenCannotDefine(): void
    {
        $this->writeFile(['settings' => [self::def('site_name')]]);
        $this->insufficientScope = true;

        $lines = self::lines($this->doctor(true), Doctor::WARN, 'insufficient_scope');

        self::assertCount(1, $lines);
    }

    public function testDoctorOnlineWarnsWhenASyncWouldClearValues(): void
    {
        $this->writeFile(['settings' => [self::def('site_name')]]);
        $this->defineAnswer = ['wouldClear' => ['site_name']];

        self::assertCount(1, self::lines($this->doctor(true), Doctor::WARN, 'zou de ingevulde waarde wissen van: site_name'));
    }

    public function testDoctorOnlineExplainsASecretMissingFromTheAnswer(): void
    {
        $this->writeFile(['settings' => [self::def('site_name'), self::def('maps_key', ['secret' => true])]]);
        $this->answer = ['settings' => ['site_name' => 'x'], 'missing' => []];

        $results = $this->doctor(true);
        $lines = self::lines($results, Doctor::WARN, 'Geheime instellingen');

        self::assertCount(1, $lines);
        self::assertStringContainsString('maps_key', $lines[0]);
        self::assertSame([], self::lines($results, Doctor::WARN, 'nog niet kent'));
        $hint = array_values(array_filter($results, static fn (array $r): bool => str_contains($r['label'], 'Geheime instellingen')))[0]['hint'];
        self::assertStringContainsString('settings:read', (string) $hint);
    }

    public function testDoctorOnlineWithoutSettingsAndFileStaysQuiet(): void
    {
        $this->answer = ['settings' => [], 'missing' => []];

        $results = $this->doctor(true);

        self::assertSame([], self::lines($results, Doctor::WARN, 'Verplichte instelling'));
        self::assertSame([], self::lines($results, Doctor::WARN, 'nog niet kent'));
    }
}
