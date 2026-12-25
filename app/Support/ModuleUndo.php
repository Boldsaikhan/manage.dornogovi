<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Хийсэн үйлдлийг буцаах, дахин хийх.
 *
 * Өөрчлөлтийн логоос өөрийн сүүлийн үйлдлийг олж сэргээнэ. Зөвхөн
 * өөрийн хийсэн үйлдэл буцаана — бусдын ажлыг хөндөхгүй.
 */
final class ModuleUndo
{
    /** Буцаах боломжтой үйлдлүүд. */
    private const UNDOABLE = ['created', 'updated', 'deleted'];

    /** Буцаах дараалалд ордог бичлэгүүд. */
    public static function undoable(User $user, string $module): ?AuditLog
    {
        return AuditLog::query()
            ->where('user_id', $user->id)
            ->where('model_type', $module)
            ->whereIn('action', self::UNDOABLE)
            ->whereNull('undone_at')
            ->latest('id')
            ->first();
    }

    /**
     * Дахин хийх бичлэг.
     *
     * Буцаасны дараа шинэ өөрчлөлт хийсэн бол дахих боломжгүй —
     * хуучин төлөв рүү буцаахад хожмын ажил алдагдах эрсдэлтэй.
     */
    public static function redoable(User $user, string $module): ?AuditLog
    {
        $entry = AuditLog::query()
            ->where('user_id', $user->id)
            ->where('model_type', $module)
            ->whereIn('action', self::UNDOABLE)
            ->whereNotNull('undone_at')
            ->orderByDesc('undone_at')
            ->orderByDesc('id')
            ->first();

        if (! $entry) {
            return null;
        }

        $newer = AuditLog::query()
            ->where('user_id', $user->id)
            ->where('model_type', $module)
            ->whereIn('action', self::UNDOABLE)
            ->whereNull('undone_at')
            ->where('created_at', '>=', $entry->undone_at)
            ->exists();

        return $newer ? null : $entry;
    }

    /**
     * Хуудсанд дамжуулах товчнуудын төлөв.
     *
     * @return array{can_undo: bool, can_redo: bool, undo_label: string, redo_label: string}
     */
    public static function state(?User $user, string $module): array
    {
        if (! $user) {
            return ['can_undo' => false, 'can_redo' => false, 'undo_label' => '', 'redo_label' => ''];
        }

        $undo = self::undoable($user, $module);
        $redo = self::redoable($user, $module);

        return [
            'can_undo' => $undo !== null,
            'can_redo' => $redo !== null,
            'undo_label' => $undo ? self::describe($undo) : '',
            'redo_label' => $redo ? self::describe($redo) : '',
        ];
    }

    /** «Засварласан — Захирамжийн төсөл» гэх мэт тайлбар. */
    public static function describe(AuditLog $entry): string
    {
        return trim($entry->actionLabel().($entry->label ? ' — '.$entry->label : ''));
    }

    /**
     * Нэг үйлдлийг буцаана.
     *
     * @param  class-string<Model>  $model
     * @return array{ok: bool, message: string}
     */
    public static function undo(User $user, string $module, string $model, callable $allows): array
    {
        $entry = self::undoable($user, $module);

        if (! $entry) {
            return ['ok' => false, 'message' => 'Буцаах үйлдэл алга.'];
        }

        $result = match ($entry->action) {
            'updated' => self::applyFields($entry, $model, $allows, 'from'),
            'created' => self::removeRow($entry, $model, $allows),
            'deleted' => self::restoreRow($entry, $model, $allows),
            default => ['ok' => false, 'message' => 'Энэ үйлдлийг буцаах боломжгүй.'],
        };

        if (! $result['ok']) {
            return $result;
        }

        $entry->forceFill(['undone_at' => now()])->save();

        return ['ok' => true, 'message' => 'Буцаалаа: '.self::describe($entry)];
    }

    /**
     * Буцаасан үйлдлийг дахин хийнэ.
     *
     * @param  class-string<Model>  $model
     * @return array{ok: bool, message: string}
     */
    public static function redo(User $user, string $module, string $model, callable $allows): array
    {
        $entry = self::redoable($user, $module);

        if (! $entry) {
            return ['ok' => false, 'message' => 'Дахин хийх үйлдэл алга.'];
        }

        $result = match ($entry->action) {
            'updated' => self::applyFields($entry, $model, $allows, 'to'),
            'created' => self::restoreRow($entry, $model, $allows),
            'deleted' => self::removeRow($entry, $model, $allows),
            default => ['ok' => false, 'message' => 'Энэ үйлдлийг дахин хийх боломжгүй.'],
        };

        if (! $result['ok']) {
            return $result;
        }

        $entry->forceFill(['undone_at' => null])->save();

        return ['ok' => true, 'message' => 'Дахин хийлээ: '.self::describe($entry)];
    }

    /**
     * Өөрчлөгдсөн баганыг хуучин (эсвэл шинэ) утга руу нь буцаана.
     *
     * @param  class-string<Model>  $model
     * @return array{ok: bool, message: string}
     */
    private static function applyFields(AuditLog $entry, string $model, callable $allows, string $side): array
    {
        $row = $model::query()->find($entry->model_id);

        if (! $row) {
            return ['ok' => false, 'message' => 'Тухайн мөр олдсонгүй — устсан байж магадгүй.'];
        }

        if (! $allows($row)) {
            return ['ok' => false, 'message' => 'Энэ мөрийг засах эрх алга.'];
        }

        $values = [];

        foreach ((array) $entry->changes as $change) {
            if (! is_array($change) || ! isset($change['field'])) {
                continue;
            }

            $values[(string) $change['field']] = ($change[$side] ?? '') === '' ? null : $change[$side];
        }

        if ($values === []) {
            return ['ok' => false, 'message' => 'Энэ бичлэгт буцаах талбар алга.'];
        }

        $row->forceFill($values)->save();

        return ['ok' => true, 'message' => ''];
    }

    /**
     * Шинээр нэмсэн мөрийг устгана (буцаах), эсвэл дахин устгана.
     *
     * @param  class-string<Model>  $model
     * @return array{ok: bool, message: string}
     */
    private static function removeRow(AuditLog $entry, string $model, callable $allows): array
    {
        $row = $model::query()->find($entry->model_id);

        if (! $row) {
            return ['ok' => true, 'message' => ''];
        }

        if (! $allows($row)) {
            return ['ok' => false, 'message' => 'Энэ мөрийг устгах эрх алга.'];
        }

        // Дахин сэргээхэд хэрэгтэй тул устгахын өмнө бүтнээр нь үлдээнэ.
        $entry->forceFill(['snapshot' => $row->getAttributes()])->save();
        $row->delete();

        return ['ok' => true, 'message' => ''];
    }

    /**
     * Устгасан мөрийг хуулбараас нь сэргээнэ.
     *
     * @param  class-string<Model>  $model
     * @return array{ok: bool, message: string}
     */
    private static function restoreRow(AuditLog $entry, string $model, callable $allows): array
    {
        $snapshot = (array) $entry->snapshot;

        if ($snapshot === []) {
            return ['ok' => false, 'message' => 'Устгасан мөрийн хуулбар үлдээгүй тул сэргээх боломжгүй.'];
        }

        if ($model::query()->whereKey($entry->model_id)->exists()) {
            return ['ok' => true, 'message' => ''];
        }

        $row = new $model;
        $row->forceFill($snapshot);
        $row->save();

        if (! $allows($row)) {
            // Эрхгүй мөрийг сэргээхгүй — шууд буцаана.
            $row->delete();

            return ['ok' => false, 'message' => 'Энэ мөрийг сэргээх эрх алга.'];
        }

        return ['ok' => true, 'message' => ''];
    }
}
