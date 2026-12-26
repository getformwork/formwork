<?php

namespace Formwork\Http;

/**
 * Classes of HTTP response statuses
 */
enum ResponseStatusType
{
    case Informational;
    case Successful;
    case Redirection;
    case ClientError;
    case ServerError;
}
