<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_api_server_does_not_serve_the_client_application(): void
    {
        $this->get('/')->assertNotFound();
    }
}
