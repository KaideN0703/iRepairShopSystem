<?php

namespace Tests;

use App\Models\RolePermission;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::clearCache();
    }
}
