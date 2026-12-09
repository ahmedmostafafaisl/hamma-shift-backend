<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseTruncation;

/**
 * For tests that need real commits (e.g. InnoDB FULLTEXT only sees committed rows). Keeps the
 * data that migrations seed, so later RefreshDatabase tests still find roles and Madinah.
 */
trait TruncatesCommittedData
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['migrations', 'roles', 'permissions', 'role_has_permissions', 'cities'];
}
