<?php

namespace Formwork\Http\Session;

/**
 * Lists the types of session messages
 */
enum MessageType: string
{
    case Info = 'info';
    case Success = 'success';
    case Warning = 'warning';
    case Error = 'error';
}
