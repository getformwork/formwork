<?php

namespace Formwork\Http;

/**
 * Lists the classes of HTTP response statuses
 */
enum ResponseStatusType
{
    case Informational;
    case Successful;
    case Redirection;
    case ClientError;
    case ServerError;
}
