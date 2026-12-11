<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\AiScanRepositoryInterface;
use App\Models\AiScan;

class EloquentAiScanRepository implements AiScanRepositoryInterface
{
    public function create(array $attributes): AiScan
    {
        return AiScan::create($attributes);
    }

    public function update(AiScan $scan, array $attributes): AiScan
    {
        $scan->update($attributes);

        return $scan;
    }
}