<?php

/*
 * Modules may depend on each other only through Contracts (docs/02-architecture/application-architecture.md §2).
 */
$modules = ['Identity', 'Region', 'Consent', 'Audit', 'Settings', 'Professional', 'Scheduling', 'Booking', 'Consultation', 'Clinical', 'Safety', 'Ledger', 'Payment', 'Review', 'Notification', 'Content'];

foreach ($modules as $module) {
    foreach (array_diff($modules, [$module]) as $other) {
        foreach (['Models', 'Infrastructure', 'Application', 'Http', 'Database'] as $internal) {
            arch("{$module} does not reach into {$other}\\{$internal}")
                ->expect("App\\Modules\\{$module}")
                ->not->toUse("App\\Modules\\{$other}\\{$internal}")
                ->ignoring("App\\Modules\\{$module}\\Database\\Seeders");
        }
    }
}

arch('domain layers stay framework-free of HTTP')
    ->expect('App\Modules\*\Domain')
    ->not->toUse(['Illuminate\Http', 'Illuminate\Support\Facades']);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('shared code does not depend on modules')
    ->expect('App\Shared')
    ->not->toUse('App\Modules');
