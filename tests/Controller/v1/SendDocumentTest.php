<?php

declare(strict_types=1);

namespace App\Tests\Controller\v1;

use App\Service\SunatFactory;
use Greenter\Cpe\ErrorType;
use Greenter\Cpe\Testing\FakeSunat;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Formato de las respuestas del API, con SUNAT simulado.
 */
class SendDocumentTest extends WebTestCase
{
    private FakeSunat $sunat;

    protected function setUp(): void
    {
        $this->sunat = new FakeSunat();
    }

    public function testSendAccepted(): void
    {
        $this->sunat->accept('4252 - Observación');
        $result = $this->send('invoice');

        $sent = $this->sunat->sent()[0];
        $this->assertSame('20480072872-01-FA99-1', $sent->name);
        $this->assertSame($sent->xml, $result['xml']);
        $this->assertSame($sent->hash, $result['hash']);
        $this->assertTrue($result['sunatResponse']['success']);
        $this->assertSame('0', $result['sunatResponse']['cdrResponse']['code']);
        $this->assertCount(1, $result['sunatResponse']['cdrResponse']['notes']);
        $this->assertStringStartsWith('PK', base64_decode($result['sunatResponse']['cdrZip'], true));
        $this->assertArrayNotHasKey('error', $result['sunatResponse']);
    }

    public function testSendRejectedWithCdr(): void
    {
        $this->sunat->reject('2335', 'Rechazado');
        $response = $this->send('note')['sunatResponse'];

        $this->assertTrue($response['success']);
        $this->assertSame('2335', $response['cdrResponse']['code']);
        $this->assertArrayNotHasKey('error', $response);
    }

    public function testSendError(): void
    {
        $this->sunat->fail(ErrorType::Connection, 'Sin conexión');
        $response = $this->send('retention')['sunatResponse'];

        $this->assertSame(['success' => false, 'error' => ['code' => 'HTTP', 'message' => 'Sin conexión']], $response);
    }

    /**
     * @dataProvider ticketDocuments
     */
    public function testSendWithTicket(string $type): void
    {
        $this->assertSame(['success' => true, 'ticket' => '1'], $this->sortKeys($this->send($type)['sunatResponse']));
    }

    public function ticketDocuments(): array
    {
        return [['summary'], ['despatch']];
    }

    public function testStatusAccepted(): void
    {
        $result = $this->status('despatch');

        $this->assertTrue($result['success']);
        $this->assertSame('0', $result['code']);
        $this->assertNotEmpty($result['cdrZip']);
    }

    public function testStatusPending(): void
    {
        $this->sunat->pending();
        $result = $this->status('summary');

        $this->assertFalse($result['success']);
        $this->assertSame('98', $result['code']);
        $this->assertSame('98', $result['error']['code']);
    }

    public function testStatusRejected(): void
    {
        $this->sunat->reject('2335', 'Rechazado');
        $result = $this->status('voided');

        $this->assertTrue($result['success']);
        $this->assertSame('99', $result['code']);
        $this->assertSame('2335', $result['cdrResponse']['code']);
        $this->assertArrayNotHasKey('error', $result);
    }

    public function testStatusRejectedDespatchWithoutCdr(): void
    {
        $this->sunat->reject('2335', 'Rechazado', false);
        $result = $this->status('despatch');

        $this->assertFalse($result['success']);
        $this->assertSame('99', $result['code']);
        $this->assertSame('2335', $result['error']['code']);
    }

    public function testStatusUnknownTicket(): void
    {
        $this->sunat->fail(ErrorType::NotFound, 'El ticket no existe');
        $result = $this->status('reversion');

        $this->assertFalse($result['success']);
        $this->assertSame('0127', $result['code']);
        $this->assertSame('0127', $result['error']['code']);
    }

    public function testPreviousFieldNamesAreBadRequest(): void
    {
        $result = $this->request('POST', '/api/v1/invoice/xml', '{"company": {"ruc": "20000000001"}}', 400);

        $this->assertStringContainsString('emisor', $result['message']);
    }

    private function send(string $type): array
    {
        return $this->request(
            'POST',
            "/api/v1/$type/send",
            file_get_contents(__DIR__."/../../Resources/documents/$type.json")
        );
    }

    private function status(string $type): array
    {
        return $this->request('GET', "/api/v1/$type/status?ticket=123");
    }

    private function request(string $method, string $url, ?string $content = null, int $status = 200): array
    {
        $client = static::createClient();
        $factory = $this->createMock(SunatFactory::class);
        $factory->method('build')->willReturn($this->sunat->sunat);
        $client->getContainer()->set(SunatFactory::class, $factory);

        $url .= (strpos($url, '?') === false ? '?' : '&').'token=123456';
        $client->request($method, $url, [], [], ['CONTENT_TYPE' => 'application/json'], $content);
        $this->assertSame($status, $client->getResponse()->getStatusCode());

        return json_decode($client->getResponse()->getContent(), true);
    }

    private function sortKeys(array $data): array
    {
        ksort($data);

        return $data;
    }
}
