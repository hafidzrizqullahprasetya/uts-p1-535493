<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'category',
        'status',
        'price',
        'location',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
        ];
    }

    public function loans(): HasMany
    {
        return $this->hasMany(AssetLoan::class);
    }
}
