<?php

namespace Formwork\Panel\Controllers;

use Formwork\Http\Response;
use Formwork\Users\Attributes\Permission;

final class DashboardController extends AbstractController
{
    /**
     * Dashboard@index action
     */
    #[Permission('panel.dashboard')]
    public function index(): Response
    {
        $this->modal('newPage')->setFieldsModel($this->site);

        return new Response($this->view('@panel.dashboard.index', [
            'title' => $this->translate('panel.dashboard.dashboard'),
        ]));
    }
}
