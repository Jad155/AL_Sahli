<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** وحدة قياس من القائمة العامة (قطعة، علبة...). ما بتنحذف، بتتعطل بس */
class Unit extends Model
{
    protected $fillable = ['name', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
