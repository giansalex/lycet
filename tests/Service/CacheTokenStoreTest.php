<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\CacheTokenStore;
use DateTime;
use Greenter\Services\Api\BasicToken;
use Greenter\Sunat\GRE\Api\AuthApiInterface;
use Greenter\Sunat\GRE\Model\ApiToken;
use Greenter\Ws\Api\ApiFactory;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

class CacheTokenStoreTest extends TestCase
{
    private const CLIENT_ID = 'test-85e5b0ae{}()/\@:';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/lycet-tokens-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new FilesystemAdapter('', 0, $this->directory))->clear();
        parent::tearDown();
    }

    public function testTokenIsSharedBetweenRequests(): void
    {
        $expire = new DateTime('+1 hour');
        $this->createStore()->set(self::CLIENT_ID, new BasicToken('token', $expire));

        $token = $this->createStore()->get(self::CLIENT_ID);
        $this->assertSame('token', $token->getValue());
        $this->assertSame($expire->getTimestamp(), $token->getExpire()->getTimestamp());
        $this->assertNull($this->createStore()->get('otro'));
    }

    public function testExpiredTokenIsRemoved(): void
    {
        $this->createStore()->set(self::CLIENT_ID, new BasicToken('token', new DateTime('+1 hour')));
        $this->createStore()->set(self::CLIENT_ID, new BasicToken('', new DateTime('@0')));

        $this->assertNull($this->createStore()->get(self::CLIENT_ID));
    }

    public function testTokenIsRequestedOnceUntilDiscarded(): void
    {
        $auth = $this->createMock(AuthApiInterface::class);
        $auth->expects($this->exactly(2))->method('getToken')
            ->willReturn(ApiToken::fromArray(['access_token' => 'token', 'token_type' => 'JWT', 'expires_in' => 3600]));

        $this->createFactory($auth)->create(self::CLIENT_ID, 'secret', 'user', 'pass');
        $this->createFactory($auth)->create(self::CLIENT_ID, 'secret', 'user', 'pass');

        $this->assertTrue($this->createFactory($auth)->discardToken(self::CLIENT_ID));
        $this->createFactory($auth)->create(self::CLIENT_ID, 'secret', 'user', 'pass');
    }

    public function testAccountsWithTheSameClientDoNotShareToken(): void
    {
        $this->createStore('20000000001MODDATOS')->set(self::CLIENT_ID, new BasicToken('token', new DateTime('+1 hour')));

        $this->assertNotNull($this->createStore('20000000001MODDATOS')->get(self::CLIENT_ID));
        $this->assertNull($this->createStore('20000000002MODDATOS')->get(self::CLIENT_ID));
    }

    /**
     * Cada petición crea su propia instancia.
     */
    private function createStore(string $account = '20000000001MODDATOS'): CacheTokenStore
    {
        return new CacheTokenStore(new FilesystemAdapter('', 0, $this->directory), $account);
    }

    private function createFactory(AuthApiInterface $auth): ApiFactory
    {
        return new ApiFactory($auth, $this->createMock(ClientInterface::class), $this->createStore(), null);
    }
}
