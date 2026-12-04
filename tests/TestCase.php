<?php

declare(strict_types=1);

namespace Tests;

use Dev1\Pey\Laravel\Facades\Pey;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pey has no sandbox: a request from a test would be a request to the
        // real thing. Every test starts on the fake, so that code which
        // reaches for Pey by mistake finds it and never the network. A test
        // that calls Pey::fake() again gets new, empty fakes.
        Pey::fake();
    }
}
