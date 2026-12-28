<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description'])]
class FamilyTree extends Model
{
    protected $hidden = ['book'];

    protected function casts(): array
    {
        return ['book' => 'array'];
    }

    public function memories(): HasMany
    {
        return $this->hasMany(Memory::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(Relationship::class);
    }

    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }
}
