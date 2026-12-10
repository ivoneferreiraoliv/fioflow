<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds fictitious demonstration data idempotently', function () {
    $original = getenv('FIOFLOW_DEMO_PASSWORD');
    $environmentValue = $_ENV['FIOFLOW_DEMO_PASSWORD'] ?? null;
    $serverValue = $_SERVER['FIOFLOW_DEMO_PASSWORD'] ?? null;
    putenv('FIOFLOW_DEMO_PASSWORD=fictitious-demo-only');
    $_ENV['FIOFLOW_DEMO_PASSWORD'] = 'fictitious-demo-only';
    $_SERVER['FIOFLOW_DEMO_PASSWORD'] = 'fictitious-demo-only';

    try {
        app(DemoSeeder::class)->run();
        app(DemoSeeder::class)->run();
    } finally {
        if ($original === false) {
            putenv('FIOFLOW_DEMO_PASSWORD');
        } else {
            putenv('FIOFLOW_DEMO_PASSWORD='.$original);
        }
        if ($environmentValue === null) {
            unset($_ENV['FIOFLOW_DEMO_PASSWORD']);
        } else {
            $_ENV['FIOFLOW_DEMO_PASSWORD'] = $environmentValue;
        }
        if ($serverValue === null) {
            unset($_SERVER['FIOFLOW_DEMO_PASSWORD']);
        } else {
            $_SERVER['FIOFLOW_DEMO_PASSWORD'] = $serverValue;
        }
    }

    $user = User::query()->where('email', 'fioflow.demo@example.test')->firstOrFail();

    expect($user->customers()->count())->toBe(1)
        ->and($user->orders()->count())->toBe(1)
        ->and($user->projects()->count())->toBe(3)
        ->and($user->workSessions()->count())->toBe(1)
        ->and($user->pricingCalculations()->count())->toBe(1)
        ->and($user->projects()->whereNull('order_id')->count())->toBe(1);
});
