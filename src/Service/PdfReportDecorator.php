<?php

declare(strict_types=1);

namespace App\Service;

use Exception;
use Greenter\Core\Report\ReportInterface;
use Greenter\Model\DocumentInterface;
use mikehaertl\wkhtmlto\Pdf;

class PdfReportDecorator implements ReportInterface
{
    /**
     * @var ReportInterface
     */
    private $htmlReport;

    /**
     * @var string
     */
    private $wkhtmlBin;
    /**
     * @var array
     */
    private $options;

    /**
     * PdfReportDecorator constructor.
     *
     * @param ReportInterface $htmlReport
     * @param string $wkhtmlBin
     * @param array $options
     */
    public function __construct(ReportInterface $htmlReport, string $wkhtmlBin, array $options)
    {
        $this->htmlReport = $htmlReport;
        $this->wkhtmlBin = $wkhtmlBin;
        $this->options = $options;
    }

    public function render(DocumentInterface $document, array $parameters = []): ?string
    {
        $pdf = new Pdf($this->options);
        $pdf->binary = $this->wkhtmlBin;
        $pdf->addPage($this->htmlReport->render($document, $parameters));

        $content = $pdf->toString();
        if ($content === false) {
            throw new Exception($pdf->getError());
        }

        return $content;
    }
}
