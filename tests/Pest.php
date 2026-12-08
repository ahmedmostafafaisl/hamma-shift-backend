<?php

declare(strict_types=1);

use Tests\TestCase;

/*
 * Feature tests boot the full Laravel application.
 * Unit and Arch tests stay framework-free and fast.
 * RefreshDatabase is opted into per file, never globally (some smoke tests run DDL).
 */
pest()->extend(TestCase::class)->in('Feature');
