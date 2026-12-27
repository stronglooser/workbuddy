<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Einfacher Zwei-Tage-Rhythmus und feste Regelwerte, unabhängig von der Vorbelegung der Dienststelle.
        config(['workbuddy.defaults.rotation_pattern' => ['24h', null]]);
    }

    //
}
