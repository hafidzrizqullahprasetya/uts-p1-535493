<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLoan extends Model
{
    use HasFactory;

    public const MAX_ACTIVE_LOANS_PER_BORROWER = 2;

    public const HIGH_VALUE_THRESHOLD = 20000000;

    public const HIGH_VALUE_MAX_DAYS = 3;

    public const STANDARD_MAX_DAYS = 14;

    protected $fillable = [
        'asset_id',
        'recorded_by_user_id',
        'borrower_name',
        'borrower_nim',
        'purpose',
        'borrowed_at',
        'due_at',
        'returned_at',
        'return_note',
    ];

    public static function normalizeNim(string $nim): string
    {
        return strtoupper(trim($nim));
    }

    protected function borrowerNim(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => self::normalizeNim($value),
        );
    }

    protected function casts(): array
    {
        return [
            'borrowed_at' => 'datetime',
            'due_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function scopeReturned(Builder $query): Builder
    {
        return $query->whereNotNull('returned_at');
    }
}
