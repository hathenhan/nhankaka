<?php

namespace Tests\Feature\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Base for the data-model tests: fresh in-memory database and strict Eloquent
 * (no lazy loading, no silently discarded or missing attributes), which is how
 * the whole application is meant to run its tests.
 */
abstract class ModelTestCase extends TestCase
{
    use RefreshDatabase;

    /** @var array{bool, bool, bool} */
    private array $previousStrictness;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousStrictness = [
            Model::preventsLazyLoading(),
            Model::preventsSilentlyDiscardingAttributes(),
            Model::preventsAccessingMissingAttributes(),
        ];

        Model::shouldBeStrict();
    }

    protected function tearDown(): void
    {
        [$lazyLoading, $discarding, $missing] = $this->previousStrictness;

        Model::preventLazyLoading($lazyLoading);
        Model::preventSilentlyDiscardingAttributes($discarding);
        Model::preventAccessingMissingAttributes($missing);

        parent::tearDown();
    }

    /**
     * Number of SQL statements the callback executes.
     */
    protected function countQueries(callable $callback): int
    {
        $count = 0;

        DB::listen(function () use (&$count): void {
            $count++;
        });

        $callback();

        // Stop counting: later listeners would otherwise keep incrementing.
        DB::getEventDispatcher()?->forget(QueryExecuted::class);

        return $count;
    }
}
