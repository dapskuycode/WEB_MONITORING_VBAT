<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class RouteShadowingTest extends TestCase
{
    use RefreshDatabase;

    public function test_partners_endpoint_is_reachable(): void
    {
        $this->getJson('/api/v1/sponsors/partners')->assertOk()->assertJsonPath('status', 'success');
    }

    public function test_no_route_is_shadowed_by_an_earlier_one(): void
    {
        $routes = app('router')->getRoutes();
        $shadowed = [];
        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $uri = '/'.preg_replace('/\{[^}]+\}/', '1', ltrim($route->uri(), '/'));
                try {
                    $hit = $routes->match(Request::create($uri, $method));
                } catch (HttpExceptionInterface) {
                    continue; // where() constraint rejects the sample value
                }
                if ($hit !== $route) {
                    $shadowed[] = "$method {$route->uri()} -> {$hit->uri()}";
                }
            }
        }
        $this->assertSame([], $shadowed);
    }
}
