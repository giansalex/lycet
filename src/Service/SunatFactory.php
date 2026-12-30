<?php

declare(strict_types=1);

namespace App\Service;

use Greenter\Cpe\Certificate;
use Greenter\Cpe\ClaveSol;
use Greenter\Cpe\GreCredentials;
use Greenter\Cpe\Service;
use Greenter\Cpe\Sunat;
use Greenter\Cpe\XmlGenerator;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Crea el cliente de SUNAT de un emisor: las credenciales y urls de empresas.json, o las del entorno.
 */
class SunatFactory
{
    private ConfigProviderInterface $config;
    private ConfigProviderInterface $fileProvider;
    private FileDataReader $fileReader;
    private XmlGenerator $generator;
    private CacheItemPoolInterface $cache;

    public function __construct(
        ConfigProviderInterface $config,
        ConfigProviderInterface $fileProvider,
        FileDataReader $fileReader,
        XmlGenerator $generator,
        CacheItemPoolInterface $cache
    ) {
        $this->config = $config;
        $this->fileProvider = $fileProvider;
        $this->fileReader = $fileReader;
        $this->generator = $generator;
        $this->cache = $cache;
    }

    /**
     * @param Service     $service Servicio que recibe el comprobante, define la url
     * @param string|null $ruc     RUC del emisor, sin él se usan las credenciales del entorno
     */
    public function build(Service $service, ?string $ruc): Sunat
    {
        $company = $this->getCompany($ruc);
        $credentials = $company ?? [
            'SOL_USER' => $this->config->get('SOL_USER'),
            'SOL_PASS' => $this->config->get('SOL_PASS'),
            'CLIENT_ID' => $this->config->get('CLIENT_ID'),
            'CLIENT_SECRET' => $this->config->get('CLIENT_SECRET'),
        ];
        $certificate = Certificate::fromPem($company === null
            ? (string)$this->fileProvider->get('certificate')
            : (string)$this->fileReader->getContents($company['certificate']));

        if ($service === Service::Guia) {
            return $this->buildGre($certificate, $credentials);
        }

        // Las urls son configurables (SUNAT beta, producción u OSE) y SOL_USER ya incluye el RUC.
        return Sunat::ose(
            $certificate,
            $this->getUrl($service === Service::OtrosCpe ? 'RE_URL' : 'FE_URL', $credentials),
            (string)$credentials['SOL_USER'],
            (string)$credentials['SOL_PASS'],
            $this->generator
        );
    }

    /**
     * El entorno (beta) no influye en las guías: siempre se envían a API_URL.
     */
    private function buildGre(Certificate $certificate, array $credentials): Sunat
    {
        $user = (string)$credentials['SOL_USER'];
        $authUrl = $this->getUrl('AUTH_URL', $credentials);

        // Sin credenciales del API solo se puede generar el XML y el PDF.
        $gre = empty($credentials['CLIENT_ID']) || empty($credentials['CLIENT_SECRET']) ? null : new GreCredentials(
            $credentials['CLIENT_ID'],
            $credentials['CLIENT_SECRET'],
            new CacheTokenStore($this->cache, $authUrl.'|'.$user),
            $this->getUrl('API_URL', $credentials),
            $authUrl
        );

        return Sunat::beta(
            $certificate,
            new ClaveSol(substr($user, 0, 11), substr($user, 11), (string)$credentials['SOL_PASS']),
            $this->generator,
            null,
            $gre
        );
    }

    private function getCompany(?string $ruc): ?array
    {
        if (empty($ruc)) {
            return null;
        }

        $companies = json_decode((string)$this->fileProvider->get('companies'), true);

        return $companies[$ruc] ?? null;
    }

    private function getUrl(string $key, array $company): string
    {
        return (string)($company[$key] ?? $this->config->get($key));
    }
}
