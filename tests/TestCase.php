<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUP(): void
    {
        parent::setUp();

        // Bloque tout appel HTTP réel non simulé par Http::fake() (notes 10.8).
        Http::preventStrayRequests();
        Notification::fake();
        Storage::fake('public');
    }
}
