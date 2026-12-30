<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RouteConfigurationTest extends TestCase
{
    #[TestWith(['GET', '/orders/create', 'orders.create'])]
    #[TestWith(['GET', '/orders/conflicts', 'orders.conflicts'])]
    #[TestWith(['GET', '/orders/123', 'orders.show'])]
    #[TestWith(['PATCH', '/orders/123', 'orders.update'])]
    #[TestWith(['PATCH', '/orders/123/stage', 'orders.stage'])]
    #[TestWith(['GET', '/orders/123/invoice', 'orders.invoice'])]
    #[TestWith(['GET', '/invoices/combined', 'invoices.combined'])]
    #[TestWith(['GET', '/bank-accounts', 'bank-accounts.index'])]
    #[TestWith(['POST', '/orders', 'orders.store'])]
    public function test_existing_endpoints_keep_their_names_and_authentication(string $method, string $path, string $name): void
    {
        $route = Route::getRoutes()->match(Request::create($path, $method));

        $this->assertSame($name, $route->getName());
        $this->assertContains('auth', $route->gatherMiddleware());
    }

    public function test_route_names_are_not_reused_by_different_endpoints(): void
    {
        $names = collect(Route::getRoutes()->getRoutes())->map(fn ($route): ?string => $route->getName())->filter()->all();

        $this->assertCount(count(array_unique($names)), $names);
    }
}
