<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel;

/**
 * The definitions file of the site settings (`content-settings.json`, in git next to the code that uses the keys), and the local check of it.
 *
 * ```json
 * { "settings": [
 *   { "key": "opening_hours", "title": "Openingstijden", "type": "hours", "public": true, "group": "Contact" },
 *   { "key": "maps_api_key", "title": "Google Maps-sleutel", "type": "text", "secret": true, "required": true }
 * ] }
 * ```
 *
 * The check mirrors what the Hub enforces (key pattern, required fields, known types, the type config), so a typo is caught before the
 * network call. The Hub stays the authority: it may still refuse a file this class accepts.
 */
final class SettingsFile
{
    public const DEFAULT_NAME = 'content-settings.json';

    public const TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'date', 'time', 'url', 'email', 'phone', 'color', 'hours'];

    /** A secret can only be one of these types. */
    public const SECRET_TYPES = ['text', 'textarea', 'url'];

    public const MAX_DEFINITIONS = 200;

    /** Keys the Hub refuses (they collide with object internals of the Hub and the JS SDK). */
    public const RESERVED_KEYS = ['constructor', 'prototype', '__proto__'];

    /** The largest integer a JavaScript number holds exactly (2^53): the Hub reads numbers as such. */
    public const MAX_SAFE_NUMBER = 9007199254740992;

    private const FIELDS = ['key', 'title', 'description', 'type', 'config', 'required', 'default', 'group', 'sortOrder', 'secret', 'public'];

    /** Absolute path of the file: the `--file` option or `content.settings_file`, else `content-settings.json` in the app root. A relative path is relative to the root. */
    public static function path(string $basePath, ?string $override = null, ?string $configured = null): string
    {
        $path = $override !== null && $override !== '' ? $override : ($configured !== null && $configured !== '' ? $configured : self::DEFAULT_NAME);

        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1 ? $path : rtrim($basePath, '/\\') . '/' . $path;
    }

    /**
     * Reads and checks a file.
     *
     * @return array{definitions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function load(string $path): array
    {
        $raw = is_file($path) ? @file_get_contents($path) : false;

        if (!is_string($raw)) {
            return ['definitions' => [], 'errors' => ['Het bestand is niet te lezen: ' . $path]];
        }

        try {
            $json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return ['definitions' => [], 'errors' => ['Geen geldige JSON: ' . $e->getMessage()]];
        }

        return self::validate($json);
    }

    /**
     * @return array{definitions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function validate(mixed $json): array
    {
        if (!is_array($json) || array_is_list($json) || !array_key_exists('settings', $json)) {
            return ['definitions' => [], 'errors' => ['Het bestand moet een object zijn met een lijst "settings".']];
        }

        $list = $json['settings'];

        if (!is_array($list) || !array_is_list($list)) {
            return ['definitions' => [], 'errors' => ['"settings" moet een lijst met definities zijn.']];
        }

        $errors = [];

        if (count($list) > self::MAX_DEFINITIONS) {
            $errors[] = 'Hooguit ' . self::MAX_DEFINITIONS . ' instellingen per project (nu ' . count($list) . ').';
        }

        $seen = [];

        foreach ($list as $index => $definition) {
            $where = 'settings[' . $index . ']';

            if (!is_array($definition) || ($definition !== [] && array_is_list($definition))) {
                $errors[] = "{$where}: moet een object zijn.";

                continue;
            }

            $key = $definition['key'] ?? null;
            $where = is_string($key) && $key !== '' ? "{$where} ({$key})" : $where;

            foreach (self::checkDefinition($definition) as $message) {
                $errors[] = "{$where}: {$message}";
            }

            if (is_string($key)) {
                if (isset($seen[$key])) {
                    $errors[] = "{$where}: de sleutel staat al bij settings[{$seen[$key]}].";
                }

                $seen[$key] ??= $index;
            }
        }

        return ['definitions' => $errors === [] ? array_map(self::objectify(...), array_values($list)) : [], 'errors' => $errors];
    }

    /**
     * An empty `config` (`{}` in the file) must stay an object on the way to the Hub: in PHP it is an empty array and would be sent as
     * `[]`, which the Hub refuses. Same for the empty default of an `hours` setting.
     *
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private static function objectify(array $definition): array
    {
        if (array_key_exists('config', $definition) && $definition['config'] === []) {
            $definition['config'] = new \stdClass();
        }

        if (($definition['type'] ?? null) === 'hours' && array_key_exists('default', $definition) && $definition['default'] === []) {
            $definition['default'] = new \stdClass();
        }

        return $definition;
    }

    /**
     * @param array<string, mixed> $d
     * @return list<string>
     */
    private static function checkDefinition(array $d): array
    {
        $errors = [];

        foreach (array_diff(array_keys($d), self::FIELDS) as $unknown) {
            $errors[] = 'onbekend veld "' . $unknown . '" (toegestaan: ' . implode(', ', self::FIELDS) . ').';
        }

        $key = $d['key'] ?? null;

        if (!is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) !== 1) {
            $errors[] = '"key" is verplicht en moet voldoen aan ^[a-z][a-z0-9_]{0,63}$ (kleine letters, cijfers en _, begin met een letter).';
        }

        if (is_string($key) && in_array($key, self::RESERVED_KEYS, true)) {
            $errors[] = '"key" mag niet "' . $key . '" heten (gereserveerd).';
        }

        $title = $d['title'] ?? null;

        if (!is_string($title) || trim($title) === '' || mb_strlen($title) > 120) {
            $errors[] = '"title" is verplicht (1 tot 120 tekens).';
        }

        $type = $d['type'] ?? null;

        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            $errors[] = '"type" is verplicht en moet er een zijn van: ' . implode(', ', self::TYPES) . '.';
            $type = null;
        }

        if (isset($d['description']) && (!is_string($d['description']) || mb_strlen($d['description']) > 500)) {
            $errors[] = '"description" moet tekst zijn van hooguit 500 tekens.';
        }

        if (isset($d['group']) && (!is_string($d['group']) || mb_strlen($d['group']) > 60)) {
            $errors[] = '"group" moet tekst zijn van hooguit 60 tekens.';
        }

        if (array_key_exists('sortOrder', $d) && (!is_int($d['sortOrder']) || $d['sortOrder'] < -10000 || $d['sortOrder'] > 10000)) {
            $errors[] = '"sortOrder" moet een geheel getal zijn van -10000 tot 10000.';
        }

        foreach (['required', 'secret', 'public'] as $flag) {
            if (array_key_exists($flag, $d) && !is_bool($d[$flag])) {
                $errors[] = "\"{$flag}\" moet true of false zijn.";
            }
        }

        if (($d['secret'] ?? false) === true) {
            if ($type !== null && !in_array($type, self::SECRET_TYPES, true)) {
                $errors[] = 'een geheim kan alleen van het type ' . implode(', ', self::SECRET_TYPES) . ' zijn.';
            }

            if (array_key_exists('default', $d) && $d['default'] !== null) {
                $errors[] = 'een geheim heeft geen standaardwaarde ("default").';
            }

            if (($d['public'] ?? false) === true) {
                $errors[] = 'een geheim kan nooit "public" zijn.';
            }
        }

        if ($type === 'number') {
            $bounds = ['default' => $d['default'] ?? null, 'config.min' => is_array($d['config'] ?? null) ? ($d['config']['min'] ?? null) : null, 'config.max' => is_array($d['config'] ?? null) ? ($d['config']['max'] ?? null) : null];

            foreach ($bounds as $name => $number) {
                if ((is_int($number) || is_float($number)) && abs($number) > self::MAX_SAFE_NUMBER) {
                    $errors[] = "\"{$name}\" is te groot: een getal mag niet boven 2^53 (9007199254740992) uitkomen.";
                }
            }
        }

        if (array_key_exists('config', $d)) {
            if (!is_array($d['config']) || ($d['config'] !== [] && array_is_list($d['config']))) {
                $errors[] = '"config" moet een object zijn.';
            } elseif ($type !== null) {
                array_push($errors, ...self::checkConfig($type, $d['config']));
            }
        } elseif ($type === 'select') {
            $errors[] = 'een keuzelijst ("select") heeft "config.options" nodig.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private static function checkConfig(string $type, array $config): array
    {
        $errors = [];

        if ($type === 'text' || $type === 'textarea') {
            $max = $type === 'text' ? 2000 : 20000;

            if (isset($config['maxLength']) && (!is_int($config['maxLength']) || $config['maxLength'] < 1 || $config['maxLength'] > $max)) {
                $errors[] = "\"config.maxLength\" moet een geheel getal zijn van 1 tot {$max}.";
            }
        }

        if ($type === 'number') {
            foreach (['min', 'max'] as $bound) {
                if (isset($config[$bound]) && !is_int($config[$bound]) && !is_float($config[$bound])) {
                    $errors[] = "\"config.{$bound}\" moet een getal zijn.";
                }
            }

            if (isset($config['min'], $config['max']) && is_numeric($config['min']) && is_numeric($config['max']) && $config['min'] > $config['max']) {
                $errors[] = '"config.min" is groter dan "config.max".';
            }

            if (isset($config['integer']) && !is_bool($config['integer'])) {
                $errors[] = '"config.integer" moet true of false zijn.';
            }
        }

        if ($type === 'select') {
            $options = $config['options'] ?? null;

            if (!is_array($options) || !array_is_list($options) || $options === [] || count($options) > 100) {
                return [...$errors, '"config.options" moet een lijst zijn van 1 tot 100 opties ({ "value": ..., "label": ... }).'];
            }

            $values = [];

            foreach ($options as $i => $option) {
                $value = is_array($option) ? ($option['value'] ?? null) : null;
                $label = is_array($option) ? ($option['label'] ?? null) : null;

                if (!is_string($value) || trim($value) === '' || mb_strlen($value) > 100 || !is_string($label) || trim($label) === '' || mb_strlen($label) > 120) {
                    $errors[] = "\"config.options[{$i}]\" heeft een \"value\" (tekst) en een tekst \"label\" nodig.";

                    continue;
                }

                if (in_array((string) $value, $values, true)) {
                    $errors[] = "\"config.options[{$i}]\": de waarde \"{$value}\" staat er al.";
                }

                $values[] = (string) $value;
            }
        }

        return $errors;
    }
}
