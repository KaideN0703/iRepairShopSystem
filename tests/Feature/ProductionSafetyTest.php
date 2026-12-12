<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProductionSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_staff_accounts_are_never_seeded_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->app->make(DatabaseSeeder::class)->run();
            $this->fail('Seeding must be refused in production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('must not run in production', $exception->getMessage());
        }

        $this->assertSame(0, User::query()->count());
    }

    public function test_links_use_https_in_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', route('home'));
    }
}
