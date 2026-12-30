<?php

declare(strict_types=1);

namespace App\Tests\Controller\v1;

use App\Service\ConfigProviderInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PdfTest extends WebTestCase
{
    private const RESOURCES = __DIR__.'/../../Resources';

    /**
     * @dataProvider documents
     */
    public function testPdf(string $type): void
    {
        $config = $this->createMock(ConfigProviderInterface::class);
        $config->method('get')->willReturnMap([
            ['certificate', file_get_contents(self::RESOURCES.'/cert.pem')],
            ['logo', file_get_contents(self::RESOURCES.'/logo.png')],
            ['companies', ''],
        ]);
        $client = static::createClient();
        $client->getContainer()->set(ConfigProviderInterface::class, $config);

        $client->request(
            'POST',
            "/api/v1/$type/pdf?token=123456",
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            file_get_contents(self::RESOURCES."/documents/$type.json")
        );

        $response = $client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(1, preg_match_all('~/Type /Page\b~', $response->getContent()), 'Debe ocupar una página');
        $this->assertStringContainsString('/Subtype /Image', $response->getContent(), 'Debe incluir el logo');
    }

    public function documents(): array
    {
        return [['invoice'], ['note'], ['summary'], ['despatch'], ['retention']];
    }
}
