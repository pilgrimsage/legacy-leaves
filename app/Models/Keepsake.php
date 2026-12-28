<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['path', 'is_image', 'file_bytes'])]
#[Hidden(['path'])]
class Keepsake extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['is_image' => 'boolean'];
    }
}
