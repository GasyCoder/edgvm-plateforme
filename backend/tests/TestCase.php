<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Rythme des e-mails propre à chaque test, sans toucher au fichier du poste.
        config(['mail.rythme_fichier' => sys_get_temp_dir().'/rythme-envoi-test-'.getmypid().'.json']);
        @unlink(config('mail.rythme_fichier'));
        // Les tests n'écrivent pas dans le journal de sécurité du poste.
        config(['logging.channels.securite' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
    }
}
