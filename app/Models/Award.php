<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class Award extends Model
{
    public const CATEGORIES = [
        'state_high' => 'Төрийн дээд одон, медаль',
        'governor_honor' => 'АЗД шагнал — өргөмжлөл, жуух',
        'governor_leading' => 'АЗД шагнал — тэргүүний',
        'other' => 'Бусад шагнал',
    ];

    public const SUBTYPES = [
        'orgomjol' => 'Өргөмжлөл',
        'juukh' => 'Жуух',
        'team' => 'Тэргүүний хамт олон',
        'employee' => 'Тэргүүний ажилтан',
    ];

    /** Таб → зөвшөөрөгдөх subtype */
    public const CATEGORY_SUBTYPES = [
        'state_high' => [],
        'governor_honor' => ['orgomjol', 'juukh'],
        'governor_leading' => ['team', 'employee'],
        'other' => [],
    ];

    /** Дээд байгууллагад уламжилсан — сонгох байгууллагууд */
    public const SUPPORTING_ORGS = [
        'Ерөнхийлөгчийн Тамгын газар',
        'Аймгийн Иргэдийн Төлөөлөгчдийн Хурал',
    ];

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function supportingOrgOptions(): array
    {
        return collect(self::SUPPORTING_ORGS)
            ->map(fn (string $name) => ['value' => $name, 'label' => $name])
            ->values()
            ->all();
    }

    protected $fillable = [
        'sort_order',
        'category',
        'subtype',
        'year',
        'surname',
        'given_name',
        'register_no',
        'age',
        'gender',
        'nominated_award',
        'years_in_country',
        'years_in_sector',
        'certified_on',
        'certificate_number',
        'award_date',
        'resolution_number',
        'position',
        'address',
        'last_award',
        'last_award_date',
        'supporting_org',
        'forwarded_on',
        'forwarded_letter_no',
        'received_award',
        'presidential_letter',
        'award_name',
        'work_sector',
        'profession',
        'job_title',
        'total_years',
        'position_years',
        'order_ref',
        'award_note',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'age' => 'integer',
            'years_in_country' => 'integer',
            'years_in_sector' => 'integer',
            'total_years' => 'integer',
            'position_years' => 'integer',
            'award_date' => 'date',
            'last_award_date' => 'date',
            'forwarded_on' => 'date',
            'certified_on' => 'date',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? (string) $this->category;
    }

    /**
     * Жагсаалтын эрэмбэ.
     *
     * Ердийн үед id — шинээр нэмсэн нь дээр гарна. `sort_order`-т утга
     * өгсөн мөр түүгээрээ эрэмбэлэгдэх тул гараар дээш гаргаж болно.
     */
    public static function sortKey(): Expression
    {
        return DB::raw('COALESCE(sort_order, id)');
    }

    public function subtypeLabel(): string
    {
        if (! $this->subtype) {
            return '';
        }

        return self::SUBTYPES[$this->subtype] ?? (string) $this->subtype;
    }

    public function fullName(): string
    {
        return trim(($this->surname ?? '').' '.($this->given_name ?? ''));
    }
}
