<?php

namespace Formwork\Panel\Controllers;

use Formwork\Authentication\Authenticator;
use Formwork\Authentication\Exceptions\AuthenticationFailedException;
use Formwork\Authentication\Exceptions\RateLimitExceededException;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Http\RedirectResponse;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Panel\Events\PanelBeforeLoginEvent;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Events\PanelLoggedOutEvent;
use Formwork\Panel\Events\PanelLoginFailedEvent;
use Formwork\Panel\PendingLogin;
use Formwork\Schemes\Schemes;
use Formwork\Users\User;

final class AuthenticationController extends AbstractController
{
    /**
     * Session key used to store the URI to redirect to after login
     */
    public const string SESSION_REDIRECT_KEY = '_formwork_redirect_to';

    /**
     * Authentication@login action
     */
    public function login(Schemes $schemes, Authenticator $authenticator, PendingLogin $pendingLogin): Response
    {
        if ($this->panel->isLoggedIn()) {
            return $this->redirect($this->generateRoute('panel.index'));
        }

        if ($pendingLogin->user() !== null) {
            if (($step = $pendingLogin->step()) !== null) {
                return $this->redirect($this->generateRoute($step));
            }

            $user = $pendingLogin->complete();
            $authenticator->completeLogin($user);

            return $this->loggedIn($user);
        }

        $fields = $schemes->get('forms.login')->fields();

        if ($this->request->method() === RequestMethod::POST) {
            $form = $this->form('login', $fields)
                ->processRequest($this->request);

            if (!$form->isValid()) {
                return $this->error(
                    $this->translate('panel.login.attempt.failed'),
                    ['fields' => $form->fields()],
                );
            }

            try {
                $user = $authenticator->verifyCredentials($form->data()->get('login'), $form->data()->get('password'));

                $steps = $this->events->dispatch(new PanelBeforeLoginEvent($user, $this->request))->steps();

                if ($steps !== []) {
                    $pendingLogin->start($user, $steps);

                    // Regenerate CSRF token
                    $this->csrfToken->generate($this->panel->csrfTokenName());

                    return $this->redirect($this->generateRoute($steps[0]));
                }

                $authenticator->completeLogin($user);

                return $this->loggedIn($user);
            } catch (RateLimitExceededException $e) {
                // Regenerate CSRF token
                $this->csrfToken->generate($this->panel->csrfTokenName());

                return $this->error(
                    $this->translate('panel.login.attempt.tooMany', round($e->getResetTime() / 60)),
                    ['fields' => $fields],
                    ResponseStatus::TooManyRequests,
                    ['Retry-After' => (string) $e->getResetTime()],
                );
            } catch (AuthenticationFailedException) {
                $this->events->dispatch(new PanelLoginFailedEvent($form->data()->get('login'), $this->request));

                return $this->error(
                    $this->translate('panel.login.attempt.failed'),
                    ['fields' => $fields],
                );
            }
        }

        return new Response($this->view('@panel.authentication.login', [
            'title'  => $this->translate('panel.login.login'),
            'fields' => $fields,
        ]));
    }

    /**
     * Authentication@logout action
     */
    public function logout(Authenticator $authenticator, PendingLogin $pendingLogin): RedirectResponse
    {
        $pendingLogin->cancel();

        try {
            $user = $this->panel->user();
            $authenticator->logout();
            $this->csrfToken->destroy($this->panel->csrfTokenName());

            $this->events->dispatch(new PanelLoggedOutEvent($user));

            if ($this->config->getString('system.panel.logoutRedirect') === 'home') {
                return $this->redirect('/');
            }

            $this->panel->notify($this->translate('panel.login.loggedOut'), 'info');
        } catch (UserNotLoggedException) {
            // Do nothing if user is not logged in, the user will be redirected to the login page
        }

        return $this->redirect($this->generateRoute('panel.index'));
    }

    /**
     * Notify the login of the given user and redirect to the page requested before the login
     */
    private function loggedIn(User $user): RedirectResponse
    {
        // Regenerate CSRF token
        $this->csrfToken->generate($this->panel->csrfTokenName());

        $this->events->dispatch(new PanelLoggedInEvent($user, $this->request));

        if (($destination = $this->request->session()->get(self::SESSION_REDIRECT_KEY)) !== null) {
            $this->request->session()->remove(self::SESSION_REDIRECT_KEY);
            return new RedirectResponse($this->panel->uri($destination));
        }

        return $this->redirect($this->generateRoute('panel.index'));
    }

    /**
     * Display login view with an error notification
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    private function error(string $message, array $data = [], ResponseStatus $responseStatus = ResponseStatus::OK, array $headers = []): Response
    {
        $defaults = ['title' => $this->translate('panel.login.login'), 'error' => true];
        $this->panel->notify($message, 'error');
        return new Response($this->view('@panel.authentication.login', [...$defaults, ...$data]), $responseStatus, $headers);
    }
}
