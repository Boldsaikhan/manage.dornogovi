<?php

namespace App\Support;

use App\Models\Award;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * «Хамааралтай» эрх — зөвхөн тухайн албан хаагчид холбоотой бүртгэл.
 */
class ModuleOwnScope
{
    /**
     * @param  Builder|Relation  $query
     */
    public static function apply(Builder|Relation $query, User $user, string $moduleKey): Builder
    {
        $builder = $query instanceof Relation ? $query->getQuery() : $query;

        if ($user->is_admin || ! ModuleAccess::scopeOwnOnly($user, $moduleKey)) {
            return $builder;
        }

        $type = ModuleAccess::find($moduleKey)['own_scope'] ?? null;

        if (! $type) {
            return $builder;
        }

        return self::applyByType($builder, $user, $moduleKey, $type);
    }

    /**
     * Модулийн хамааралтай шүүлтийг тухайн модулийн эрхээс үл хамааран хэрэглэнэ
     * (жнь: самбарын «Харах (хамааралтай)»).
     *
     * @param  Builder|Relation  $query
     */
    public static function applyOwnRecords(Builder|Relation $query, User $user, string $moduleKey): Builder
    {
        $builder = $query instanceof Relation ? $query->getQuery() : $query;

        if ($user->is_admin) {
            return $builder;
        }

        $type = ModuleAccess::find($moduleKey)['own_scope'] ?? null;

        if (! $type || $type === 'dashboard') {
            return $builder;
        }

        return self::applyByType($builder, $user, $moduleKey, $type);
    }

    public static function allows(User $user, string $moduleKey, Model $record): bool
    {
        if ($user->is_admin) {
            return true;
        }

        // «Удирдах (хэлтсийн)» — зөвхөн өөрийн нэгжийн хэсгийн мөр.
        if (ModuleAccess::scopeUnitOnly($user, $moduleKey)) {
            return self::belongsToUnitSection($user, $record);
        }

        if (! ModuleAccess::scopeOwnOnly($user, $moduleKey)) {
            return true;
        }

        $type = ModuleAccess::find($moduleKey)['own_scope'] ?? null;

        if (! $type) {
            return false;
        }

        return self::allowsByType($user, $moduleKey, $record, $type);
    }

    /**
     * Үүрэг даалгавар нь тухайн хэрэглэгчийн нэгжийн хэсэгт байгаа эсэх.
     */
    private static function belongsToUnitSection(User $user, Model $record): bool
    {
        if (! $record instanceof \App\Models\Task) {
            return false;
        }

        $record->loadMissing('source');
        $user->loadMissing('department:id,name');

        return $record->source?->isUnitMemberSection($user) ?? false;
    }

    private static function applyByType(Builder $builder, User $user, string $moduleKey, string $type): Builder
    {
        return match ($type) {
            'user_id' => $builder->where('user_id', $user->id),
            'created_by' => $builder->where('created_by', $user->id),
            'public_read_own_write' => self::applyPublicReadOwnWrite($builder, $user, $moduleKey),
            'lead_user_id' => $builder->where('lead_user_id', $user->id),
            'person_name' => self::applyPersonNameScope($builder, $user, 'person_name'),
            'archive_responsible' => self::applyArchiveScope($builder, $user),
            'award_person' => self::applyAwardPersonScope($builder, $user),
            'task_assignee' => self::applyTaskAssigneeScope($builder, $user),
            default => $builder,
        };
    }

    private static function allowsByType(User $user, string $moduleKey, Model $record, string $type): bool
    {
        return match ($type) {
            'user_id' => (int) $record->user_id === (int) $user->id,
            'created_by' => (int) $record->created_by === (int) $user->id,
            'public_read_own_write' => self::allowsPublicReadOwnWrite($user, $moduleKey, $record),
            'lead_user_id' => (int) $record->lead_user_id === (int) $user->id,
            'person_name' => PersonName::matchesUser($user, $record->person_name ?? null),
            'archive_responsible' => PersonName::matchesUser($user, $record->responsible_name ?? null)
                || ((int) ($record->created_by ?? 0) === (int) $user->id),
            'award_person' => $record instanceof Award && self::awardMatchesUser($user, $record),
            'task_assignee' => PersonName::matchesUser($user, $record->responsible ?? null)
                || PersonName::matchesUser($user, $record->collaborator ?? null),
            default => false,
        };
    }

    /**
     * Үүрэг даалгаврыг responsible/collaborator нэрээр шүүнэ (эрхээс үл хамааран).
     *
     * @param  Builder|Relation  $query
     */
    public static function restrictTasksToAssignee(Builder|Relation $query, User $user): Builder
    {
        $builder = $query instanceof Relation ? $query->getQuery() : $query;

        return self::applyTaskAssigneeScope($builder, $user);
    }

    /**
     * «Удирдах (хамааралтай)» эрхтэй хэрэглэгч зөвхөн өөрт хамааралтай мөр үүсгэнэ.
     *
     * @param  array<string, mixed>  $data
     */
    public static function assertCanCreate(User $user, string $moduleKey, array $data = []): void
    {
        if ($user->is_admin || ! ModuleAccess::scopeOwnOnly($user, $moduleKey)) {
            return;
        }

        $type = ModuleAccess::find($moduleKey)['own_scope'] ?? null;

        abort_unless($type, 403, 'Энэ модульд хамааралтай бүртгэл үүсгэх боломжгүй.');

        $allowed = match ($type) {
            'person_name' => PersonName::matchesUser($user, $data['person_name'] ?? $user->name),
            'award_person' => self::awardDataMatchesUser($user, $data),
            default => true,
        };

        abort_unless($allowed, 403, 'Зөвхөн өөрт хамааралтай бүртгэл үүсгэнэ.');
    }

    /**
     * Журам гэх мэт: харах нь бүгдийг, оруулах/удирдах нь зөвхөн өөрийнх.
     */
    private static function applyPublicReadOwnWrite(Builder $query, User $user, string $moduleKey): Builder
    {
        if (ModuleAccess::level($user, $moduleKey) === 'view_own') {
            return $query;
        }

        return $query->where('created_by', $user->id);
    }

    private static function allowsPublicReadOwnWrite(User $user, string $moduleKey, Model $record): bool
    {
        if (ModuleAccess::level($user, $moduleKey) === 'view_own') {
            return true;
        }

        return (int) ($record->created_by ?? 0) === (int) $user->id;
    }

    /**
     * Архив — хариуцах албан хаагчийн нэр, эсвэл өөрийн нэмсэн мөр.
     *
     * Хадгаламжийн нэгжийг хүний нөөцийн ажилтан нэг дор оруулдаг тул
     * «хэн оруулсан» гэдгээр шүүвэл бусдад хоосон харагдана. Хэргийн
     * жагсаалтад хариуцагчийн нэр бичигддэг — түүгээр нь холбоно.
     */
    private static function applyArchiveScope(Builder $query, User $user): Builder
    {
        $patterns = PersonName::matchPatterns($user);

        return $query->where(function (Builder $inner) use ($patterns, $user): void {
            $inner->where('created_by', $user->id);

            foreach ($patterns as $pattern) {
                $inner->orWhere('responsible_name', 'like', '%'.$pattern.'%');

                $compact = preg_replace('/\s+/u', '', $pattern) ?? '';

                if ($compact !== '' && $compact !== $pattern) {
                    $inner->orWhereRaw("REPLACE(responsible_name, ' ', '') like ?", ['%'.$compact.'%']);
                }
            }
        });
    }

    private static function applyPersonNameScope(Builder $query, User $user, string $column): Builder
    {
        return self::applyNameLikeScope($query, $user, [$column]);
    }

    /**
     * Шагналын бүртгэлийг тухайн албан хаагчийнхаар шүүнэ.
     *
     * Шагналын хүснэгтэд овог, нэр тусдаа баганад байна. Урьд нь нэрийн
     * ХЭВ МАЯГААР (concat … like) ч гэсэн тааруулдаг байсан тул «Гунаажав
     * Болдсайхан», «Бархаа Болдсайхан» хоёр нь «Б.Болдсайхан» хэрэглэгчид
     * хоёулаа харагддаг байв — өөр хүний шагнал.
     *
     * Одоо овог, нэр ХОЁУЛАА таарсан байх ёстой. Овог нь зөвхөн эхний
     * үсгээрээ мэдэгдэж байхад мөрийн овог бүтнээр бичигдсэн бол тэр нь
     * тухайн хүн мөн эсэхийг батлах боломжгүй тул ХАРУУЛАХГҮЙ.
     */
    private static function applyAwardPersonScope(Builder $query, User $user): Builder
    {
        $rule = self::awardNameRule($user);

        if ($rule === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $inner) use ($rule) {
            $inner->where(function (Builder $both) use ($rule) {
                $both->where('given_name', $rule['given']);

                if ($rule['initials'] !== []) {
                    $both->whereIn('surname', $rule['initials']);
                } elseif ($rule['surname_prefix'] !== null) {
                    $both->where('surname', 'like', $rule['surname_prefix']);
                }
            });

            // Овог хоосон, нэр нь «Г.Болдсайхан» хэлбэрээр бичигдсэн мөр.
            $inner->orWhere(function (Builder $short) use ($rule) {
                $short->where(function (Builder $empty) {
                    $empty->whereNull('surname')->orWhere('surname', '');
                })->where('given_name', $rule['short']);
            });
        });
    }

    /**
     * Хэрэглэгчийн нэрийг шагналын хүснэгтийн багануудтай тулгах дүрэм.
     *
     * @return array{given: string, short: string, initials: array<int, string>, surname_prefix: ?string}|null
     */
    private static function awardNameRule(User $user): ?array
    {
        [$surname, $given] = PersonName::splitUserName($user);

        $given = trim($given);

        if ($given === '') {
            return null;
        }

        $surname = trim($surname);
        $bare = rtrim($surname, '.');
        $isInitial = $bare !== '' && mb_strlen($bare) === 1;

        return [
            'given' => $given,
            'short' => PersonName::short($user->name),
            'initials' => $isInitial ? [$bare, $bare.'.'] : [],
            'surname_prefix' => (! $isInitial && $surname !== '') ? $surname.'%' : null,
        ];
    }

    private static function applyTaskAssigneeScope(Builder $query, User $user): Builder
    {
        return self::applyNameLikeScope($query, $user, ['responsible', 'collaborator']);
    }

    /**
     * @param  list<string>  $columns
     */
    private static function applyNameLikeScope(Builder $query, User $user, array $columns): Builder
    {
        $patterns = PersonName::matchPatterns($user);

        if ($patterns === [] || $columns === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $inner) use ($columns, $patterns): void {
            foreach ($columns as $column) {
                foreach ($patterns as $pattern) {
                    $inner->orWhere($column, 'like', '%'.$pattern.'%');
                    $compact = preg_replace('/\s+/u', '', $pattern) ?? '';
                    if ($compact !== '' && $compact !== $pattern) {
                        $inner->orWhereRaw('REPLACE('.$column.", ' ', '') like ?", ['%'.$compact.'%']);
                    }
                }
            }
        });
    }

    private static function awardMatchesUser(User $user, Award $award): bool
    {
        return self::awardDataMatchesUser($user, [
            'surname' => $award->surname,
            'given_name' => $award->given_name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * Нэг мөр тухайн хэрэглэгчийнх мөн эсэх — applyAwardPersonScope-той
     * яг ижил дүрэм.
     */
    private static function awardDataMatchesUser(User $user, array $data): bool
    {
        $rule = self::awardNameRule($user);

        if ($rule === null) {
            return false;
        }

        $rowGiven = trim((string) ($data['given_name'] ?? ''));
        $rowSurname = trim((string) ($data['surname'] ?? ''));

        $same = fn (string $a, string $b) => mb_strtolower($a) === mb_strtolower($b);

        // Овоггүй мөр: нэр нь бүтэн богино хэлбэрээр бичигдсэн байж болно.
        if ($rowSurname === '') {
            return $same($rowGiven, $rule['short']);
        }

        if (! $same($rowGiven, $rule['given'])) {
            return false;
        }

        if ($rule['initials'] !== []) {
            foreach ($rule['initials'] as $initial) {
                if ($same($rowSurname, $initial)) {
                    return true;
                }
            }

            return false;
        }

        if ($rule['surname_prefix'] === null) {
            return false;
        }

        return str_starts_with(
            mb_strtolower($rowSurname),
            mb_strtolower(rtrim($rule['surname_prefix'], '%')),
        );
    }
}
