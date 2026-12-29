<?php

namespace Formwork\Controllers;

use Formwork\Http\JsonResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Throwable;

/**
 * Responds with an error page when a request cannot be handled
 */
final class ErrorsController extends AbstractController implements ErrorsControllerInterface
{
    /**
     * ErrorsController@error action
     *
     * @param array<string, mixed> $data
     */
    public function error(ResponseStatus $responseStatus = ResponseStatus::InternalServerError, ?Throwable $throwable = null, array $data = []): Response
    {
        Response::cleanOutputBuffers();

        if ($this->config->getBool('system.debug.enabled') || $this->request->isLocalhost()) {
            $data['throwable'] = $throwable;
        }

        if ($this->request->isXmlHttpRequest()) {
            $message = $responseStatus->message();
            if (isset($data['throwable'])) {
                $message .= ': ' . $data['throwable']->getMessage();
            }
            $response = JsonResponse::error($message, $responseStatus);
        } else {
            $response = new Response($this->view(
                '@system.errors.error',
                [
                    'status'  => $responseStatus->code(),
                    'message' => $responseStatus->message(),
                    ...$data,
                ],
            ), $responseStatus);
        }

        if ($throwable !== null) {
            error_log("Uncaught {$throwable}");
        }

        return $response;
    }

    /**
     * ErrorsController@notFound action
     */
    public function notFound(): Response
    {
        return $this->error(ResponseStatus::NotFound);
    }

    /**
     * ErrorsController@internalServerError action
     */
    public function internalServerError(Throwable $throwable): Response
    {
        return $this->error(ResponseStatus::InternalServerError, $throwable);
    }

    /**
     * ErrorsController@forbidden action
     */
    public function forbidden(): Response
    {
        return $this->error(ResponseStatus::Forbidden);
    }
}
