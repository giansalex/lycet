<?php

declare(strict_types=1);

namespace App\Service;

use Greenter\Cpe\Error;
use Greenter\Cpe\ErrorType;
use Greenter\Cpe\Result;
use Greenter\Cpe\Service;
use Greenter\Model\Response\BaseResult;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\Error as ResponseError;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;

/**
 * Convierte el resultado de greenter/cpe al formato de respuesta del API (sunatResponse).
 *
 * `success` indica que SUNAT entregó un CDR o un ticket: un comprobante rechazado con CDR también es `true`,
 * y el motivo está en `cdrResponse`. El CDR se devuelve en base64.
 */
class ResultConverter
{
    private const STATUS_OK = '0';
    private const STATUS_PENDING = '98';
    private const STATUS_ERROR = '99';

    public function fromSend(Result $result): BaseResult
    {
        if ($result->isPending()) {
            return (new SummaryResult())->setTicket($result->ticket->number)->setSuccess(true);
        }

        $response = new BillResult();
        if ($result->cdr === null) {
            return $response->setError($this->getError($result->error));
        }

        return $this->fillCdr($response, $result);
    }

    public function fromStatus(Result $result): StatusResult
    {
        $response = new StatusResult();
        if ($result->isPending()) {
            return $response
                ->setCode(self::STATUS_PENDING)
                ->setError(new ResponseError(
                    self::STATUS_PENDING,
                    'El procesamiento del comprobante aún no ha terminado'
                ));
        }

        $isGre = $result->ticket?->service === Service::Guia;
        if ($result->cdr !== null) {
            $this->fillCdr($response, $result);
            $response->setCode($result->isAccepted() ? self::STATUS_OK : self::STATUS_ERROR);
            // En los servicios SOAP, el motivo de un rechazo solo se informa en el CDR.
            if ($result->isFailed() || $isGre) {
                $response->setError($this->getError($result->error));
            }

            return $response;
        }

        return $response
            ->setCode($this->getErrorCode($result, $isGre))
            ->setError($this->getError($result->error));
    }

    /**
     * Código de estado de un ticket sin CDR. En los servicios SOAP es el mismo código del error, y en el API de
     * guías es 99 si procesó el ticket y encontró un error en el comprobante.
     */
    private function getErrorCode(Result $result, bool $isGre): ?string
    {
        $error = $result->error;
        if (!$isGre) {
            return ctype_digit((string)$error?->code) ? $error->code : null;
        }

        $isDocumentError = $error?->type === ErrorType::Request && $error->httpStatus === null;

        return $result->isRejected() || $isDocumentError ? self::STATUS_ERROR : null;
    }

    private function fillCdr(BillResult $response, Result $result): BillResult
    {
        $response
            ->setCdrResponse($result->cdr)
            ->setCdrZip(base64_encode((string)$result->cdrZip))
            ->setSuccess(true);

        return $response;
    }

    private function getError(?Error $error): ?ResponseError
    {
        return $error === null ? null : new ResponseError($error->code, $error->message);
    }
}
