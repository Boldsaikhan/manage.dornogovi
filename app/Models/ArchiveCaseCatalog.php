<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ҮЖ-ийн нэг зүйл — гарчиг, хадгалах хугацаа.
 */
class ArchiveCaseCatalog extends Model
{
    protected $table = 'archive_case_catalog';

    protected $fillable = [
        'item_no', 'sub', 'section', 'title',
        'retention_paper', 'retention_digital', 'note', 'sort_order',
    ];

    /** «ҮЖ №10а» — бүртгэлд бичигдэх зүйлийн дугаар. */
    public function code(): string
    {
        $no = trim((string) $this->item_no);

        if ($no === '') {
            return '';
        }

        return 'ҮЖ №'.$no.trim((string) $this->sub);
    }

    /**
     * Бүртгэлд бичигдэх хадгалах хугацаа: «ҮЖ №10а Байнга».
     *
     * Хугацаа нь хоосон бол (цаасаар хадгалдаггүй) хоосон буцаана —
     * зүйлийн дугаарыг ганцаар нь бичихгүй.
     */
    public function retention(string $kind): string
    {
        $value = trim((string) ($kind === 'digital' ? $this->retention_digital : $this->retention_paper));

        if ($value === '') {
            return '';
        }

        return trim($this->code().' '.$value);
    }

    /** Гарчиг, зүйлийн дугаараар хайна. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('title', 'like', '%'.$term.'%')
                ->orWhere('item_no', $term)
                ->orWhere('section', 'like', '%'.$term.'%');
        });
    }
}
