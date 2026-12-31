<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ConfigProviderInterface;
use App\Service\FileDataReader;
use App\Service\SunatFactory;
use Greenter\Cpe\CpeException;
use Greenter\Cpe\Service;
use Greenter\Cpe\Sunat;
use Greenter\Cpe\XmlGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class SunatFactoryTest extends TestCase
{
    private const ENV = [
        'SOL_USER' => '20000000001MODDATOS',
        'SOL_PASS' => 'moddatos',
        'CLIENT_ID' => 'id',
        'CLIENT_SECRET' => 'secret',
        'FE_URL' => 'https://sunat.example.com/fe',
        'RE_URL' => 'https://sunat.example.com/re',
        'API_URL' => 'https://sunat.example.com/api',
        'AUTH_URL' => 'https://sunat.example.com/auth',
    ];

    /**
     * @dataProvider services
     */
    public function testBuildWithEnvironment(Service $service): void
    {
        $this->assertInstanceOf(Sunat::class, $this->createFactory()->build($service, '20000000001'));
        $this->assertInstanceOf(Sunat::class, $this->createFactory()->build($service, null));
    }

    public function services(): array
    {
        return [[Service::Factura], [Service::OtrosCpe], [Service::Guia]];
    }

    /**
     * @dataProvider companyUrls
     */
    public function testUsesCompanyUrl(Service $service, string $key): void
    {
        $factory = $this->createFactory(['20000000002' => [
            'SOL_USER' => '20000000002MODDATOS',
            'SOL_PASS' => 'moddatos',
            'certificate' => 'cert.pem',
            'CLIENT_ID' => 'id',
            'CLIENT_SECRET' => 'secret',
            $key => 'http://empresa.example.com',
        ]]);
        $factory->build($service, '20000000001'); // otra empresa: urls del entorno

        $this->expectException(CpeException::class);
        $this->expectExceptionMessage("https: 'http://empresa.example.com'");
        $factory->build($service, '20000000002');
    }

    public function companyUrls(): array
    {
        return [
            [Service::Factura, 'FE_URL'],
            [Service::OtrosCpe, 'RE_URL'],
            [Service::Guia, 'API_URL'],
            [Service::Guia, 'AUTH_URL'],
        ];
    }

    public function testCompanyWithoutGreCredentialsCanSignDespatch(): void
    {
        $factory = $this->createFactory(['20000000002' => [
            'SOL_USER' => '20000000002MODDATOS',
            'SOL_PASS' => 'moddatos',
            'certificate' => 'cert.pem',
        ]]);

        $this->assertInstanceOf(Sunat::class, $factory->build(Service::Guia, '20000000002'));
    }

    private function createFactory(array $companies = []): SunatFactory
    {
        $resources = __DIR__.'/../Resources';

        return new SunatFactory(
            $this->createConfig(self::ENV),
            $this->createConfig([
                'certificate' => file_get_contents("$resources/cert.pem"),
                'companies' => $companies ? json_encode($companies) : '',
            ]),
            new FileDataReader($resources),
            new XmlGenerator(),
            new ArrayAdapter()
        );
    }

    private function createConfig(array $values): ConfigProviderInterface
    {
        $config = $this->createMock(ConfigProviderInterface::class);
        $config->method('get')->willReturnCallback(static function (string $key) use ($values) {
            return $values[$key] ?? '';
        });

        return $config;
    }
}
