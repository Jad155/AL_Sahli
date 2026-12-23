<?php

namespace App\Console\Commands;

use App\Services\InvoiceService;
use Illuminate\Console\Command;

class ExpireDrafts extends Command
{
    protected $signature = 'invoices:expire-drafts';

    protected $description = 'إلغاء المسودات يلي خلصت مدتها (DRAFT_TTL_MINUTES) وإرجاع مخزونها';

    public function handle(InvoiceService $invoices): int
    {
        $this->info("انلغت {$invoices->expireDueDrafts()} مسودة.");

        return self::SUCCESS;
    }
}
