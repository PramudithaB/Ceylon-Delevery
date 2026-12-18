<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Tests run on SQLite, which can't show this MySQL/MariaDB behaviour, so guard the source:
 * a NOT NULL timestamp column without an explicit default can silently get
 * "ON UPDATE CURRENT_TIMESTAMP" and be overwritten on every update.
 */
class MigrationTimestampTest extends TestCase
{
    public function test_required_timestamp_columns_have_an_explicit_default(): void
    {
        $offenders = [];

        foreach (glob(__DIR__.'/../../database/migrations/*.php') as $file) {
            foreach (file($file) as $n => $line) {
                if (preg_match("/->timestamp\\('([a-z_]+)'\\)(?!.*(nullable|useCurrent|default))/", $line, $m)) {
                    $offenders[] = basename($file).':'.($n + 1)." {$m[1]}";
                }
            }
        }

        $this->assertSame([], $offenders, 'Add ->useCurrent() or ->nullable() to these timestamp columns');
    }
}
