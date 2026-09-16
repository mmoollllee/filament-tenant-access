<?php

declare(strict_types=1);

use Mmoollllee\FilamentTenantAccess\TenantAccess;
use Mmoollllee\FilamentTenantAccess\Tests\ConfiguredTestCase;
use Mmoollllee\FilamentTenantAccess\Tests\TestCase;

uses(TestCase::class)->in('Unit');

// Configuration read while the application boots (the route path, its
// middleware) cannot be changed from inside a test, so those tests get an
// application booted with a host-style configuration from the start.
uses(ConfiguredTestCase::class)->in('Configured');

uses()->beforeEach(function (): void {
    TenantAccess::flush();
})->in('Unit', 'Configured');
