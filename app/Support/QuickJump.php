<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Толгой самбарын хайлт — бичсэн үгээр холбогдох цэс, бүртгэл рүү үсэрнэ.
 *
 * Хэрэглэгчийн эрхээр хязгаарлагдана: харах эрхгүй цэсийн нэр ч,
 * бүртгэл ч хайлтад гарахгүй. Зөвхөн өөртэй нь холбоотойг харах
 * эрхтэй хүнд бусдын мөр харагдахгүй.
 */
class QuickJump
{
    /** Нийт хэдэн санал буцаах. */
    public const LIMIT = 8;

    /** Нэг цэснээс хэдэн мөр авах. */
    private const PER_MODULE = 3;

    /** Хайлт эхлэх хамгийн богино урт. */
    public const MIN_LENGTH = 2;

    /** Мөрийн нэрлэлтэд ороход утгагүй багана. */
    private const SKIP_COLUMNS = [
        'id', 'created_at', 'updated_at', 'deleted_at',
        'created_by', 'updated_by', 'user_id', 'password', 'remember_token',
    ];

    /**
     * @return list<array{type: string, module: string, label: string, detail: string, href: string}>
     */
    public static function search(?User $user, string $query): array
    {
        $needle = trim($query);

        if (! $user || mb_strlen($needle) < self::MIN_LENGTH) {
            return [];
        }

        $hits = self::modules($user, $needle);

        foreach (self::searchableModules($user) as $moduleKey => $config) {
            if (count($hits) >= self::LIMIT) {
                break;
            }

            foreach (self::rows($user, $moduleKey, $config, $needle) as $row) {
                $hits[] = $row;

                if (count($hits) >= self::LIMIT) {
                    break;
                }
            }
        }

        return array_slice($hits, 0, self::LIMIT);
    }

    /**
     * Цэсний нэрээр таарсан сонголтууд.
     *
     * @return list<array{type: string, module: string, label: string, detail: string, href: string}>
     */
    private static function modules(User $user, string $needle): array
    {
        $found = [];

        foreach (ModuleAccess::navFor($user) as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $label = (string) ($item['label'] ?? '');

                if (! self::matches($label, $needle) || empty($item['route'])) {
                    continue;
                }

                $found[] = [
                    'type' => 'module',
                    'module' => (string) ($item['key'] ?? ''),
                    'label' => $label,
                    'detail' => (string) ($group['label'] ?? ''),
                    'href' => route((string) $item['route']),
                ];
            }
        }

        return $found;
    }

    /**
     * Хэрэглэгчийн харж болох, хайлт дэмждэг цэсүүд.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function searchableModules(User $user): array
    {
        $allowed = [];

        foreach ((array) config('module_resources', []) as $key => $config) {
            if (empty($config['model']) || ! ModuleVisibility::isEnabled($key)) {
                continue;
            }

            if (! ModuleAccess::canView($user, $key)) {
                continue;
            }

            $allowed[$key] = $config;
        }

        return $allowed;
    }

    /**
     * Нэг цэснээс таарсан мөрүүд.
     *
     * @param  array<string, mixed>  $config
     * @return list<array{type: string, module: string, label: string, detail: string, href: string}>
     */
    private static function rows(User $user, string $moduleKey, array $config, string $needle): array
    {
        $definition = ModuleAccess::find($moduleKey);

        if (! $definition || empty($definition['route'])) {
            return [];
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $config['model'];
        $columns = self::textColumns($modelClass);

        if ($columns === []) {
            return [];
        }

        $query = $modelClass::query();
        ModuleOwnScope::apply($query, $user, $moduleKey);

        $query->where(function (Builder $inner) use ($columns, $needle) {
            foreach ($columns as $column) {
                $inner->orWhere($column, 'like', '%'.$needle.'%');
            }
        });

        $found = [];

        foreach ($query->latest('id')->limit(self::PER_MODULE)->get() as $row) {
            $found[] = [
                'type' => 'row',
                'module' => $moduleKey,
                'label' => self::rowLabel($row, $columns, $needle),
                'detail' => (string) $definition['label'],
                'href' => route((string) $definition['route'], ['q' => $needle, 'row' => $row->getKey()]),
            ];
        }

        return $found;
    }

    /**
     * Хайж болох бичвэр багануудыг хүснэгтээс нь тодорхойлно.
     *
     * @param  class-string<Model>  $modelClass
     * @return list<string>
     */
    private static function textColumns(string $modelClass): array
    {
        static $cache = [];

        if (array_key_exists($modelClass, $cache)) {
            return $cache[$modelClass];
        }

        $table = (new $modelClass)->getTable();
        $columns = [];

        try {
            foreach (Schema::getColumns($table) as $column) {
                $name = (string) $column['name'];
                $type = Str::lower((string) ($column['type_name'] ?? $column['type'] ?? ''));

                if (in_array($name, self::SKIP_COLUMNS, true)) {
                    continue;
                }

                if (! Str::contains($type, ['char', 'text', 'string'])) {
                    continue;
                }

                $columns[] = $name;
            }
        } catch (\Throwable $e) {
            // Хүснэгт бэлэн биш — хайлтгүй орхино.
            $columns = [];
        }

        return $cache[$modelClass] = $columns;
    }

    /**
     * Мөрийг нэг мөрөөр нэрлэнэ — таарсан утгыг нь урд нь тавина.
     *
     * @param  list<string>  $columns
     */
    private static function rowLabel(Model $row, array $columns, string $needle): string
    {
        $matched = [];
        $rest = [];

        foreach ($columns as $column) {
            $raw = $row->getAttribute($column);

            // JSON багана массив болж хувирдаг — нэрлэлтэд ороход тохирохгүй.
            if (is_array($raw) || is_object($raw)) {
                continue;
            }

            $value = trim((string) $raw);

            if ($value === '') {
                continue;
            }

            if (self::matches($value, $needle)) {
                $matched[] = $value;
            } else {
                $rest[] = $value;
            }
        }

        $parts = array_slice([...$matched, ...$rest], 0, 3);

        return $parts === []
            ? '#'.$row->getKey()
            : Str::limit(implode(' · ', $parts), 90);
    }

    /** Том, жижиг үсэг ялгахгүй харьцуулна (кирилл үсэгт ч ажиллана). */
    private static function matches(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }
}
