<?php

declare(strict_types=1);

namespace App\Tests\OpenApi;

use App\OpenApi\OpenApiGenerator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

class OpenApiSpecTest extends KernelTestCase
{
    private const API_PREFIX = '/api/v1';

    /**
     * @var OpenApiGenerator
     */
    private $generator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->generator = static::getContainer()->get(OpenApiGenerator::class);
    }

    public function testSwaggerFileIsUpToDate(): void
    {
        $this->assertSame(
            $this->generator->dump(),
            file_get_contents(self::$kernel->getProjectDir() . '/public/swagger.yaml'),
            'public/swagger.yaml está desactualizado: ejecuta "php bin/console app:openapi:dump" y commitea el resultado.'
        );
    }

    public function testEveryRouteIsDocumented(): void
    {
        $documented = [];
        foreach ($this->generator->generate()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method) . ' ' . $path;
            }
        }

        $routes = [];
        /** @var RouterInterface $router */
        $router = static::getContainer()->get('router');
        foreach ($router->getRouteCollection() as $route) {
            if (strpos($route->getPath(), self::API_PREFIX . '/') !== 0) {
                continue;
            }
            foreach ($route->getMethods() as $method) {
                $routes[] = $method . ' ' . substr($route->getPath(), strlen(self::API_PREFIX));
            }
        }

        sort($documented);
        sort($routes);
        $this->assertSame($routes, $documented, 'Las rutas de la API y los paths de config/openapi/base.yaml no coinciden.');
    }

    public function testEveryReferenceExists(): void
    {
        $spec = $this->generator->generate();
        preg_match_all('~"#/components/(\w+)/(\w+)"~', json_encode($spec, JSON_UNESCAPED_SLASHES), $refs, PREG_SET_ORDER);

        $this->assertNotEmpty($refs);
        foreach ($refs as [$ref, $section, $name]) {
            $this->assertArrayHasKey($name, $spec['components'][$section] ?? [], 'Referencia rota: ' . $ref);
        }
    }
}
