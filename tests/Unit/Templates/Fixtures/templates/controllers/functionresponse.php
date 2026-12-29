<?php

use Formwork\Http\RedirectResponse;

return static fn(): RedirectResponse => new RedirectResponse('/elsewhere/');
