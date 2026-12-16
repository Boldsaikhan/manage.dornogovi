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
     * Дэлгэцийн дээд ирмэгийн чимэглэл — нэгийг нь сонгоно.
     *
     * @return array<string, string>
     */
    public static function trims(): array
    {
        return [
            'none' => 'Чимэглэлгүй',
            'lights' => 'Гэрлэн чимэглэл',
            'garland' => 'Гацуурын чимэглэл',
            'branches' => 'Гацуурын мөчир',
            'stars' => 'Гялалзах одод',
        ];
    }

    /** Анхны дуу — админ цонхноос солино. */
    public const DEFAULT_MUSIC = 'clf-hOmQQ5U';

    /**
     * YouTube-ийн холбоосоос бичлэгийн дугаарыг салгана.
     *
     * Админ бүтэн холбоос (жагсаалт, цагийн тэмдэгтэй ч байж болно)
     * эсвэл зүгээр дугаарыг нь хуулж тавьж болно.
     */
    public static function videoId(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        // youtu.be/XXXX, /embed/XXXX, /shorts/XXXX
        if (preg_match('~(?:youtu\\.be/|/embed/|/shorts/|/live/)([A-Za-z0-9_-]{11})~', $value, $m)) {
            return $m[1];
        }

        // ?v=XXXX
        if (preg_match('~[?&]v=([A-Za-z0-9_-]{11})~', $value, $m)) {
            return $m[1];
        }

        // Зөвхөн дугаар.
        if (preg_match('~^[A-Za-z0-9_-]{11}$~', $value)) {
            return $value;
        }

        return '';
    }

    /**
     * @return array{mode: string, snow: bool, trim: string, hat: bool, greeting: string, music: string}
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

        // Хуучин «lights» тохиргоог ирмэгийн чимэглэл рүү шилжүүлнэ.
        $trim = array_key_exists('trim', $saved)
            ? (string) $saved['trim']
            : (($saved['lights'] ?? true) ? 'lights' : 'none');

        return [
            'mode' => in_array($mode, self::modes(), true) ? $mode : 'auto',
            'snow' => (bool) ($saved['snow'] ?? true),
            'trim' => array_key_exists($trim, self::trims()) ? $trim : 'lights',
            'hat' => (bool) ($saved['hat'] ?? true),
            'greeting' => (string) ($saved['greeting'] ?? 'Шинэ жилийн мэнд хүргэе!'),
            'music' => self::videoId((string) ($saved['music'] ?? self::DEFAULT_MUSIC)),
        ];
    }

    /**
     * @param  array{mode?: string, snow?: bool, trim?: string, hat?: bool, greeting?: string, music?: string}  $values
     */
    public static function save(array $values): void
    {
        $mode = (string) ($values['mode'] ?? 'auto');
        $trim = (string) ($values['trim'] ?? 'lights');

        AppSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => json_encode([
                'mode' => in_array($mode, self::modes(), true) ? $mode : 'auto',
                'snow' => (bool) ($values['snow'] ?? false),
                'trim' => array_key_exists($trim, self::trims()) ? $trim : 'lights',
                'hat' => (bool) ($values['hat'] ?? false),
                'greeting' => trim((string) ($values['greeting'] ?? '')),
                'music' => self::videoId((string) ($values['music'] ?? '')),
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
     * Эдгээр нь байгууллагын ерөнхий тохиргоо. Хэрэглэгч бүр өөрийн
     * хөтөч дээрээ үүнийг дарж өөрчилж болно.
     *
     * @return array{active: bool, snow: bool, trim: string, hat: bool, greeting: string, music: string}
     */
    public static function state(?Carbon $now = null): array
    {
        $saved = self::all();

        $active = $saved['mode'] === 'on'
            || ($saved['mode'] === 'auto' && self::inSeason($now));

        return [
            'active' => $active,
            'snow' => $active && $saved['snow'],
            'trim' => $active ? $saved['trim'] : 'none',
            'hat' => $active && $saved['hat'],
            'greeting' => $active ? $saved['greeting'] : '',
            'music' => $active ? $saved['music'] : '',
        ];
    }
}
