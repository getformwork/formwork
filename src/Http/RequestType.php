<?php

namespace Formwork\Http;

/**
 * Types of request handled by routes
 */
enum RequestType: string
{
    case Http = 'HTTP';
    case XmlHttpRequest = 'XHR';
}
