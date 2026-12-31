<?php
/**
 * Created by PhpStorm.
 * User: Giansalex
 * Date: 17/02/2018
 * Time: 21:47
 */

namespace App\Service;

use Greenter\Core\Report\ReportInterface;
use Greenter\Cpe\DocumentType;
use Greenter\Cpe\Sunat;
use Greenter\Model\DocumentInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Class DocumentRequest
 */
class DocumentRequest implements DocumentRequestInterface
{
    /**
     * @var RequestStack
     */
    private $requestStack;
    /**
     * @var RequestParserInterface
     */
    private $parser;
    /**
     * @var ContainerInterface
     */
    private $container;

    public function __construct(
        RequestStack $requestStack,
        RequestParserInterface $parser,
        ContainerInterface $container)
    {
        $this->requestStack = $requestStack;
        $this->parser = $parser;
        $this->container = $container;
    }

    /**
     * Get Result. 
     * @param string $class
     * @return Response
     */
    public function send(string $class): Response
    {
        $document = $this->getDocument($class);
        $sunat = $this->getSunat($document);

        $signed = $sunat->sign($document);
        $result = $sunat->send($signed);

        $data = [
            'xml' => $signed->xml,
            'hash' => $signed->hash,
            'sunatResponse' => $this->container->get(ResultConverter::class)->fromSend($result)
        ];

        return $this->json($data);
    }

    /**
     * Get Xml.
     *
     * @param string $class
     * @return Response
     */
    public function xml(string $class): Response
    {
        $document = $this->getDocument($class);
        $signed = $this->getSunat($document)->sign($document);

        return $this->file($signed->xml, $signed->name.'.xml', 'text/xml');
    }

    /**
     * Get Pdf.
     * 
     * @param string $class
     * @return Response
     */
    public function pdf(string $class): Response
    {
        $document = $this->getDocument($class);
        $params = $this->getKeyContent("parameters");

        $company = $document->getEmisor();
        $jsonCompanies = $this->getParameter('companies');
        $ruc = $company->getRuc();
        if (empty($companies) && ($companies = json_decode($jsonCompanies, true)) && array_key_exists($ruc, $companies)) {
            $logo = $this->getFile($companies[$ruc]['logo']);
        } else {
            $logo = $this->getParameter('logo');
        }

        $logo = $params['system']['logo'] ?? $logo;
        if (!empty($logo) && !Logo::isValid($logo)) {
            throw new BadRequestHttpException(Logo::INVALID_MESSAGE);
        }

        $parameters = [
            'system' => [
                'logo' => $logo,
                'hash' => $this->getSunat($document)->sign($document)->hash,
            ],
            'user' => [
                'header' => '',
                'extras' => $params['user']['extras'] ?? [],
            ]
        ];

        $report = $this->getReport();
        $pdf = $report->render($document, $parameters);

        return $this->file($pdf, $document->getName() . '.pdf', 'application/pdf');
    }

    /**
     * Get parsed document.
     *
     * @param string $class
     * @return DocumentInterface
     */
    public function getDocument(string $class): DocumentInterface
    {
        $request = $this->requestStack->getCurrentRequest();

        $document = $this->parser->getObject($request, $class);
        if ($document->getEmisor() === null) {
            throw new BadRequestHttpException('El campo "emisor" es obligatorio.');
        }

        return $document;
    }

    private function getSunat(DocumentInterface $document): Sunat
    {
        $service = DocumentType::of(get_class($document))->service();

        return $this->container->get(SunatFactory::class)->build($service, $document->getEmisor()->getRuc());
    }

    /**
     * @return array
     */
    private function getKeyContent(string $key): ?array
    {
        $request = $this->requestStack->getCurrentRequest();

        return $this->parser->getKey($request, $key);
    }

    private function getReport(): ReportInterface
    {
        return $this->container->get(ReportInterface::class);
    }

    private function json($data, int $status = 200, array $headers = [])
    {
        $json = $this->container->get('serializer')->serialize($data, 'json');

        return new JsonResponse($json, $status, $headers, true);
    }

    private function file($content, string $fileName, string $contentType): Response
    {
        $response = new Response($content);

        // Create the disposition of the file
        $disposition = $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $fileName
        );

        // Set the content disposition
        $response->headers->set('Content-Disposition', $disposition);
        $response->headers->set('Content-Type', $contentType);

        return $response;
    }

    private function getParameter($key): string
    {
        $config = $this->container->get(ConfigProviderInterface::class);

        return $config->get($key);
    }

    private function getFile($filename): string
    {
        $config = $this->container->get(FileDataReader::class);

        return $config->getContents($filename);
    }
}
