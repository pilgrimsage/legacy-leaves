<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Audit
{
    public static function record(string $action, ?int $subject = null): void
    {
        DB::table('audit_events')->insert(['actor' => auth()->id(), 'action' => $action, 'subject' => $subject, 'created_at' => now()]);
    }
}
