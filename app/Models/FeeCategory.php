<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class FeeCategory extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_optional' => 'boolean',
            'varies_by_term' => 'boolean',
            'retired_at' => 'datetime',
        ];
    }
}
