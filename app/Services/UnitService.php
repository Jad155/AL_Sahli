<?php

namespace App\Services;

use App\Models\Unit;
use Illuminate\Support\Collection;

/** قائمة وحدات القياس العامة */
class UnitService
{
    /** المعطلة كمان: المنتجات يلي مستعملتها لسا بتعرضها */
    public function list(): Collection
    {
        return Unit::query()->orderBy('id')->get();
    }

    public function create(array $attributes): Unit
    {
        return Unit::create($attributes);
    }

    public function update(Unit $unit, array $attributes): Unit
    {
        $unit->update($attributes);

        return $unit;
    }
}
