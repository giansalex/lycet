<?php

declare(strict_types=1);

namespace App\Service;

use Dompdf\Dompdf;
use Dompdf\Options;
use Greenter\Core\Report\ReportInterface;
use Greenter\Model\DocumentInterface;

/**
 * Convierte a PDF la representación impresa en HTML.
 */
class PdfReportDecorator implements ReportInterface
{
    /**
     * Las plantillas miden en px: con el valor por defecto (96) se imprimen más grandes y ocupan más páginas.
     */
    private const DPI = 120;

    private ReportInterface $htmlReport;
    private string $cacheDir;

    /**
     * @param string $cacheDir Directorio con permisos de escritura, para las métricas de las fuentes
     */
    public function __construct(ReportInterface $htmlReport, string $cacheDir)
    {
        $this->htmlReport = $htmlReport;
        $this->cacheDir = $cacheDir;
    }

    public function render(DocumentInterface $document, array $parameters = []): ?string
    {
        $options = new Options();
        $options->setDefaultPaperSize('a4');
        $options->setDefaultMediaType('print');
        $options->setDpi(self::DPI);
        $options->setFontCache($this->cacheDir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml((string)$this->htmlReport->render($document, $parameters));
        $dompdf->render();

        return $dompdf->output();
    }
}
