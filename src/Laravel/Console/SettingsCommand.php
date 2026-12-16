<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel\Console;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Laravel\SettingsFile;
use Illuminate\Console\Command;

/**
 * `php artisan fsc:settings sync`: sends the definitions of `content-settings.json` to FullStack Hub (`ContentClient::$settings->define()`).
 * Additive: definitions that are not in the file stay, unless `--prune` (then they go, with their value). `--dry-run` changes nothing and
 * prints what would happen. A real sync first does a dry run: when it would wipe the filled-in value of a setting (type, secret, options
 * or limits changed, or `--prune` of a setting that has a value) nothing is written and the exit code is 1, unless `--allow-clear`
 * (never put that in the entrypoint). No file = a message and exit 0. An unreachable Hub is a warning and exit 1: call it from an entrypoint with
 * `|| true`, so a Hub outage never blocks the start of the site.
 */
final class SettingsCommand extends Command
{
    protected $signature = 'fsc:settings
        {action=sync : sync: send the definitions of content-settings.json to the Hub}
        {--dry-run : Only show what would change}
        {--prune : Also remove definitions (and their values) that are not in the file}
        {--force : Do not ask for confirmation with --prune}
        {--allow-clear : Allow the sync to wipe the filled-in value of settings whose definition changes incompatibly (never in the entrypoint)}
        {--file= : Path of the definitions file (default: content-settings.json in the app root, or content.settings_file)}';

    protected $description = 'Synchronise the site settings definitions (content-settings.json) with FullStack Hub';

    public function handle(): int
    {
        if ($this->argument('action') !== 'sync') {
            $this->error('Onbekende actie "' . $this->argument('action') . '". Gebruik: php artisan fsc:settings sync');

            return self::FAILURE;
        }

        $explicit = $this->option('file');
        $path = SettingsFile::path(base_path(), is_string($explicit) ? $explicit : null, (string) config('content.settings_file'));

        if (! is_file($path)) {
            if (is_string($explicit) && $explicit !== '') {
                $this->error('Bestand niet gevonden: ' . $path);

                return self::FAILURE;
            }

            $this->line('Geen ' . basename($path) . ' gevonden: er is niets te synchroniseren.');

            return self::SUCCESS;
        }

        $loaded = SettingsFile::load($path);

        if ($loaded['errors'] !== []) {
            $this->error(basename($path) . ' is niet geldig:');
            foreach ($loaded['errors'] as $message) {
                $this->line('  - ' . $message);
            }

            return self::FAILURE;
        }

        $prune = (bool) $this->option('prune');
        $dryRun = (bool) $this->option('dry-run');

        if ($prune && ! $dryRun && ! $this->option('force') && $this->input->isInteractive()
            && ! $this->confirm('Met --prune verdwijnen instellingen die niet in het bestand staan, mét hun ingevulde waarde. Doorgaan?', false)) {
            $this->line('Afgebroken: er is niets gewijzigd.');

            return self::FAILURE;
        }

        $allowClear = (bool) $this->option('allow-clear');

        try {
            $settings = $this->laravel->make(ContentClient::class)->settings;

            if (! $dryRun && ! $allowClear) {
                // Look first: a sync that would wipe what the customer filled in must be a conscious choice.
                $preview = $settings->define($loaded['definitions'], $prune, true);

                if ($preview['wouldClear'] !== []) {
                    $this->warnWouldClear($preview['wouldClear']);

                    return self::FAILURE;
                }
            }

            $result = $settings->define($loaded['definitions'], $prune, $dryRun, [], $allowClear);
        } catch (ContentException $e) {
            if ($e->errorCode() === 'would_clear') {
                $this->warnWouldClear($e->keys());
            } elseif (in_array($e->errorCode(), ['network_error', 'timeout'], true) || $e->status() >= 500 || $e->status() === 0) {
                $this->warn('De Hub is niet bereikbaar (' . $e->errorCode() . '): de instellingen zijn niet gesynchroniseerd. Probeer het later opnieuw.');
            } elseif ($e->errorCode() === 'insufficient_scope') {
                $this->error('Het servertoken mag geen definities synchroniseren (insufficient_scope): geef het de scope settings:define in het portaal (Instellingen > API-tokens).');
            } else {
                $this->error('De Hub weigert de definities (' . $e->errorCode() . ', HTTP ' . $e->status() . '): ' . $e->getMessage());
            }

            return self::FAILURE;
        }

        $this->line($dryRun ? 'Proefrun: er is niets gewijzigd. Dit zou gebeuren:' : 'Instellingen gesynchroniseerd (' . basename($path) . '):');

        $groups = [
            'created' => 'Aangemaakt',
            'updated' => 'Bijgewerkt',
            'unchanged' => 'Ongewijzigd',
            'deleted' => 'Verwijderd',
            'cleared' => 'Waarde gewist',
        ];

        if ($dryRun) {
            $groups['wouldClear'] = 'Waarde gaat verloren';
        }

        $any = false;

        foreach ($groups as $name => $label) {
            if ($result[$name] !== []) {
                $any = true;
                $this->line(sprintf('  %-14s %s', $label . ':', implode(', ', $result[$name])));
            }
        }

        if (! $any) {
            $this->line('  Niets te doen.');
        }

        return self::SUCCESS;
    }

    /** @param list<string> $keys */
    private function warnWouldClear(array $keys): void
    {
        $this->error('Niets gesynchroniseerd: de klant verliest de ingevulde waarde van: ' . ($keys === [] ? '(onbekend)' : implode(', ', $keys)) . '.');
        $this->line('Draai met --allow-clear als dat de bedoeling is (niet in het entrypoint).');
    }
}
