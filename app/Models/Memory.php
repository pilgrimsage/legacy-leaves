<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['person_id', 'partner_id', 'kind', 'occurred', 'title', 'place', 'body', 'in_book'])]
class Memory extends Model
{
    protected function casts(): array
    {
        return ['in_book' => 'boolean'];
    }

    public function files(): HasMany
    {
        return $this->hasMany(Keepsake::class);
    }
}
