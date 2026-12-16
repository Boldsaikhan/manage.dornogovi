<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Carbon;

/**
 * Шинэ жилийн төрх.
 *
 * Админ цонхноос асаана. «Хуваарь» горимд 12 сарын 15-наас 1 сарын
 * 15 хүртэл өөрөө асч, дараа нь өөрөө унтарна — жил бүр гараар
 * хөндөх шаардлагагүй.
 */
class SeasonalTheme
{
    private const KEY = 'theme.newyear';

    /** Хуваарийн цонх — 12/15-аас 1/15 хүртэл. */
    private const FROM = [12, 15];

    private const TO = [1, 15];

    /** @return list<string> */
    public static function modes(): array
    {
        return ['off', 'auto', 'on'];
    }

    /**
     * @return array{mode: string, snow: bool, lights: bool, greeting: string}
     */
    public static function all(): array
    {
        try {
            $raw = AppSetting::query()->where('key', self::KEY)->value('value');
        } catch (\Throwable $e) {
            // Хүснэгт бэлэн биш (migration-аас өмнө).
            $raw = null;
        }

        $saved = $raw ? json_decode((string) $raw, true) : null;
        $saved = is_array($saved) ? $saved : [];

        $mode = (string) ($saved['mode'] ?? 'auto');

        return [
            'mode' => in_array($mode, self::modes(), true) ? $mode : 'auto',
            'snow' => (bool) ($saved['snow'] ?? true),
            'lights' => (bool) ($saved['lights'] ?? true),
            'greeting' => (string) ($saved['greeting'] ?? 'Шинэ жилийн мэнд хүргэе!'),
        ];
    }

    /**
     * @param  array{mode?: string, snow?: bool, lights?: bool, greeting?: string}  $values
     */
    public static function save(array $values): void
    {
        $mode = (string) ($values['mode'] ?? 'auto');

        AppSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => json_encode([
                'mode' => in_array($mode, self::modes(), true) ? $mode : 'auto',
                'snow' => (bool) ($values['snow'] ?? false),
                'lights' => (bool) ($values['lights'] ?? false),
                'greeting' => trim((string) ($values['greeting'] ?? '')),
            ], JSON_UNESCAPED_UNICODE)]
        );
    }

    /** Хуваарийн цонх дотор байна уу. */
    public static function inSeason(?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();
        $month = (int) $now->month;
        $day = (int) $now->day;

        if ($month === self::FROM[0]) {
            return $day >= self::FROM[1];
        }

        if ($month === self::TO[0]) {
            return $day <= self::TO[1];
        }

        return false;
    }

    /**
     * Хуудсанд дамжуулах төлөв.
     *
     * @return array{active: bool, snow: bool, lights: bool, greeting: string}
     */
    public static function state(?Carbon $now = null): array
    {
        $saved = self::all();

        $active = $saved['mode'] === 'on'
            || ($saved['mode'] === 'auto' && self::inSeason($now));

        return [
            'active' => $active,
            'snow' => $active && $saved['snow'],
            'lights' => $active && $saved['lights'],
            'greeting' => $active ? $saved['greeting'] : '',
        ];
    }
}
