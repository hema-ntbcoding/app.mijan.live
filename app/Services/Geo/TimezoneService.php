<?php

namespace App\Services\Geo;

class TimezoneService
{
    protected static ?array $options = null;

    /**
     * Timezone select options (auto + UTC + all PHP timezone identifiers with current offset).
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        if (static::$options !== null) {
            return static::$options;
        }

        $options = [
            'auto' => 'Auto (Device Timezone)',
            'UTC' => 'UTC (UTC+00:00)',
        ];

        $ids = timezone_identifiers_list();
        sort($ids);
        $now = now();

        foreach ($ids as $id) {
            if ($id === 'UTC') {
                continue;
            }

            try {
                $options[$id] = $id.' (UTC'.$now->copy()->setTimezone($id)->format('P').')';
            } catch (\Throwable) {
                $options[$id] = $id;
            }
        }

        return static::$options = $options;
    }

    /**
     * Allowed values for validation.
     *
     * @return list<string>
     */
    public static function allowed(): array
    {
        return array_keys(static::options());
    }

    public static function normalize(?string $timezone): string
    {
        $timezone = trim((string) $timezone);

        return ($timezone === '' || ! in_array($timezone, static::allowed(), true)) ? 'auto' : $timezone;
    }
}
