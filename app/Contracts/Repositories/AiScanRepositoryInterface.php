<?php

namespace App\Contracts\Repositories;

use App\Models\AiScan;

interface AiScanRepositoryInterface
{
    public function create(array $attributes): AiScan;

    public function update(AiScan $scan, array $attributes): AiScan;
}