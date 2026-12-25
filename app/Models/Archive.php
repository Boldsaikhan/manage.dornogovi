<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Archive extends Model
{
    protected $fillable = [
        'scope', 'section', 'unit', 'row_no', 'index_code',
        'title', 'period', 'volume', 'page_count', 'retention', 'retention_digital', 'archive_due',
        'responsible', 'responsible_name', 'note',
        'category', 'year', 'file_path', 'description', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'archive_due' => 'date',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
