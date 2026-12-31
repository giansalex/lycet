<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use Greenter\Services\Api\BasicToken;
use Greenter\Services\Api\TokenStoreInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Guarda el token del API de guías en la caché de la aplicación, para reutilizarlo entre peticiones hasta que venza.
 */
class CacheTokenStore implements TokenStoreInterface
{
    private CacheItemPoolInterface $cache;
    private string $account;

    /**
     * @param CacheItemPoolInterface $cache
     * @param string                 $account Dueño del token: varias empresas pueden usar el mismo client_id (ejm: beta)
     */
    public function __construct(CacheItemPoolInterface $cache, string $account)
    {
        $this->cache = $cache;
        $this->account = $account;
    }

    public function get(?string $id): ?BasicToken
    {
        $item = $this->cache->getItem($this->getKey($id));
        if (!$item->isHit()) {
            return null;
        }

        ['value' => $value, 'expire' => $expire] = $item->get();

        return new BasicToken($value, new \DateTime('@'.$expire));
    }

    public function set(?string $id, BasicToken $token): void
    {
        $expire = $token->getExpire()->getTimestamp();
        if ($expire <= time()) {
            $this->cache->deleteItem($this->getKey($id));

            return;
        }

        $this->cache->save(
            $this->cache->getItem($this->getKey($id))
                ->set(['value' => $token->getValue(), 'expire' => $expire])
                ->expiresAt(new DateTimeImmutable('@'.$expire))
        );
    }

    /**
     * Hash: PSR-6 no permite algunos caracteres en una clave.
     */
    private function getKey(?string $id): string
    {
        return 'gre_token.'.hash('sha256', $this->account.'|'.$id);
    }
}
