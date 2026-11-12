<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_home_redirects_to_the_dashboard(): void
    {
        $this->get(route('home'))->assertRedirect('/dashboard');
    }
}
