<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Les tests n'écrivent pas dans le journal de sécurité du poste.
        config(['logging.channels.securite' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
    }
}
