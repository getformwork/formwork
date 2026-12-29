<?php

namespace Formwork\Http;

/**
 * Lists the types of requests that routes can respond to
 */
enum RequestType: string
{
    case Http = 'HTTP';
    case XmlHttpRequest = 'XHR';
}
