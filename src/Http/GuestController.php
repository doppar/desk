<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Account\EmailVerification;
use Doppar\Desk\Account\Feature;
use Doppar\Desk\Account\Login;
use Doppar\Desk\Account\PasswordReset;
use Doppar\Desk\Account\Registration;
use Doppar\Desk\Account\Users;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\RedirectResponse;
use Phaseolies\Support\Facades\Auth;

class GuestController extends Controller
{
    /**
     * Show the login page
     *
     * @return Response|RedirectResponse
     */
    public function login(): Response|RedirectResponse
    {
        $this->ensure(Feature::Login);

        if ($this->access->isAllowed()) {
            return redirect($this->desk->url());
        }

        $name = Users::model()->getAuthKeyName();
        $isEmail = $name === 'email';

        return $this->screen('Log in', [
            'text' => 'Welcome back. Log in to continue.',
            'notice' => (string) session()->pull('desk.notice'),
            'fields' => [
                ['name' => 'email', 'label' => $isEmail ? 'Email address' : ucfirst(str_replace('_', ' ', $name)), 'type' => $isEmail ? 'email' : 'text', 'complete' => 'username'],
                ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'complete' => 'current-password', 'link' => Feature::PasswordReset->isOn() ? ['forgot-password', 'Forgot your password?'] : null],
                ['name' => 'remember', 'label' => 'Remember me', 'type' => 'checkbox'],
            ],
            'button' => 'Log in',
            'links' => Feature::Registration->isOn() ? [['register', 'Create an account', 'New here?']] : [],
        ]);
    }

    /**
     * Log in
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function attempt(Request $request): JsonResponse
    {
        $this->ensure(Feature::Login);

        return $this->attemptTo(fn(): array => ['url' => app(Login::class)->attempt($this->input($request))]);
    }

    /**
     * Ask for the code of an authenticator app
     *
     * @param Request $request
     * @return Response|RedirectResponse
     */
    public function twoFactor(Request $request): Response|RedirectResponse
    {
        $this->ensure(Feature::Login);

        if (app(Login::class)->pendingUser() === null) {
            return redirect($this->desk->url('login'));
        }

        $isRecovery = $this->text($request, 'recovery') !== '';

        return $this->screen('Two-factor authentication', [
            'text' => $isRecovery ? 'Type one of the recovery codes you saved. Each code works once.' : 'Type the 6 digits that your authenticator app shows.',
            'fields' => [
                ['name' => 'code', 'label' => $isRecovery ? 'Recovery code' : 'Code', 'type' => $isRecovery ? 'text' : 'code', 'complete' => $isRecovery ? 'off' : 'one-time-code'],
                ...($isRecovery ? [['name' => 'recovery', 'label' => '', 'type' => 'hidden', 'value' => '1']] : []),
            ],
            'button' => 'Continue',
            'links' => [
                $isRecovery ? ['two-factor', 'Use your authenticator app', ''] : ['two-factor?recovery=1', 'Use a recovery code', ''],
                ['login', 'Back to log in', ''],
            ],
        ]);
    }

    /**
     * Finish the login with a code
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function complete(Request $request): JsonResponse
    {
        $this->ensure(Feature::Login);

        return $this->attemptTo(fn(): array => ['url' => app(Login::class)->complete($this->input($request))]);
    }

    /**
     * Show the form that sends a link to choose a new password
     *
     * @return Response
     */
    public function forgot(): Response
    {
        $this->ensure(Feature::PasswordReset);

        return $this->screen('Forgot your password?', [
            'text' => 'Type your email address and we send you a link to choose a new one.',
            'notice' => (string) session()->pull('desk.notice'),
            'fields' => [['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'complete' => 'username']],
            'button' => 'Send the link',
            'links' => [['login', 'Back to log in', '']],
        ]);
    }

    /**
     * Send a link to choose a new password
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sendReset(Request $request): JsonResponse
    {
        $this->ensure(Feature::PasswordReset);

        return $this->attemptTo(fn(): array => ['notice' => PasswordReset::request($this->input($request))]);
    }

    /**
     * Show the form that saves a new password
     *
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @return Response|RedirectResponse
     */
    public function reset(string $id, string $expires, string $signature): Response|RedirectResponse
    {
        $this->ensure(Feature::PasswordReset);
        $user = PasswordReset::user($id, $expires, $signature);

        if ($user === null) {
            session()->put('desk.notice', 'That link does not work any more. Ask for a new one.');

            return redirect($this->desk->url('forgot-password'));
        }

        return $this->screen('Choose a new password', [
            'text' => 'Use at least 8 characters.',
            'fields' => [
                ['name' => 'username', 'label' => '', 'type' => 'hidden', 'value' => (string) $user->email],
                ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'complete' => 'new-password'],
                ['name' => 'password_confirmation', 'label' => 'New password again', 'type' => 'password', 'complete' => 'new-password'],
            ],
            'button' => 'Save the password',
            'links' => [],
        ]);
    }

    /**
     * Save a new password
     *
     * @param Request $request
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @return JsonResponse
     */
    public function saveReset(Request $request, string $id, string $expires, string $signature): JsonResponse
    {
        $this->ensure(Feature::PasswordReset);

        return $this->attemptTo(function () use ($request, $id, $expires, $signature): array {
            PasswordReset::complete($id, $expires, $signature, $this->input($request));
            session()->put('desk.notice', 'Your new password is saved. Log in with it.');

            return ['url' => $this->desk->url('login')];
        });
    }

    /**
     * Show the form that creates an account
     *
     * @return Response|RedirectResponse
     */
    public function register(): Response|RedirectResponse
    {
        $this->ensure(Feature::Registration);

        if ($this->access->isAllowed()) {
            return redirect($this->desk->url());
        }

        return $this->screen('Create an account', [
            'text' => 'It takes less than a minute.',
            'fields' => [
                ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'complete' => 'name'],
                ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'complete' => 'username'],
                ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'complete' => 'new-password'],
                ['name' => 'password_confirmation', 'label' => 'Password again', 'type' => 'password', 'complete' => 'new-password'],
            ],
            'button' => 'Create account',
            'links' => [['login', 'Log in', 'Already have an account?']],
        ]);
    }

    /**
     * Create an account
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $this->ensure(Feature::Registration);

        return $this->attemptTo(function () use ($request): array {
            $url = app(Registration::class)->register($this->input($request));

            return $url === null
                ? ['notice' => 'Your account is ready. You can log in as soon as an administrator gives it access.']
                : ['url' => $url];
        });
    }

    /**
     * Ask somebody to confirm their email address
     *
     * @return Response|RedirectResponse
     */
    public function notice(): Response|RedirectResponse
    {
        $user = Auth::user();

        if ($user === null || !EmailVerification::isPending($user)) {
            return redirect($this->desk->url());
        }

        return $this->screen('Confirm your email address', [
            'text' => "We sent a link to {$user->email}. Open it to continue.",
            'notice' => (string) session()->pull('desk.notice'),
            'fields' => [],
            'button' => 'Send the link again',
            'links' => [],
            'canLogOut' => true,
        ]);
    }

    /**
     * Send the link that confirms an email address again
     *
     * @return JsonResponse
     */
    public function resend(): JsonResponse
    {
        $user = Auth::user();

        return $this->attemptTo(function () use ($user): array {
            if ($user === null || !EmailVerification::isPending($user)) {
                return ['url' => $this->desk->url()];
            }

            EmailVerification::resend($user);

            return ['notice' => 'We sent a new link. It works for one day.'];
        });
    }

    /**
     * Confirm an email address
     *
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @return RedirectResponse
     */
    public function verify(string $id, string $expires, string $signature): RedirectResponse
    {
        $this->ensure(Feature::EmailVerification);

        $isVerified = EmailVerification::verify($id, $expires, $signature);
        $user = $this->access->user();

        if ($user === null || EmailVerification::isPending($user)) {
            session()->put('desk.notice', $isVerified ? 'Your email address is confirmed.' : 'That link does not work any more. Log in to get a new one.');
        }

        return redirect($this->desk->url($user === null ? 'login' : 'verify-email'));
    }

    /**
     * Log out
     *
     * @return JsonResponse
     */
    public function logout(): JsonResponse
    {
        Auth::logout();

        return $this->json(['url' => Feature::Login->isOn() ? $this->desk->url('login') : '/']);
    }

    /**
     * Stop when the panel does not offer a feature
     *
     * @param Feature $feature
     * @return void
     */
    private function ensure(Feature $feature): void
    {
        if (!$feature->isOn()) {
            abort(404, 'This page does not exist.');
        }
    }

    /**
     * Show a page with one small form
     *
     * @param string $title
     * @param array<string, mixed> $screen
     * @return Response
     */
    private function screen(string $title, array $screen): Response
    {
        return $this->page('desk::guest', [
            'title' => $title,
            'schema' => ['url' => $this->desk->url()],
            'screen' => $screen + ['notice' => '', 'canLogOut' => false],
        ]);
    }
}
