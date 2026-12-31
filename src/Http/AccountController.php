<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Account\Account;
use Doppar\Desk\Account\Devices;
use Doppar\Desk\Account\Feature;
use Doppar\Desk\Account\TwoFactor;
use Doppar\Desk\History\Recorder;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Support\Facades\Auth;

class AccountController extends Controller
{
    /**
     * Show the settings of the current user
     *
     * @param string $team
     * @return Response
     */
    public function show(string $team = ''): Response
    {
        $user = $this->user();
        $twoFactor = new TwoFactor($user);

        return $this->page('desk::account', [
            'title' => Words::of('Settings'),
            'schema' => ['url' => $this->desk->url('account'), 'email' => (string) $user->email],
            'profileFields' => [
                ['name' => 'name', 'label' => Words::of('Name'), 'type' => 'text', 'complete' => 'name', 'value' => (string) $user->name],
                ['name' => 'email', 'label' => Words::of('Email address'), 'type' => 'email', 'complete' => 'email', 'value' => (string) $user->email],
                ['name' => 'current_password', 'label' => Words::of('Current password'), 'type' => 'password', 'complete' => 'current-password', 'help' => Words::of('Needed to change your email address.'), 'isHidden' => true],
            ],
            'passwordFields' => [
                ['name' => 'current_password', 'label' => Words::of('Current password'), 'type' => 'password', 'complete' => 'current-password'],
                ['name' => 'password', 'label' => Words::of('New password'), 'type' => 'password', 'complete' => 'new-password', 'help' => Words::of('Use at least 8 characters.')],
                ['name' => 'password_confirmation', 'label' => Words::of('New password again'), 'type' => 'password', 'complete' => 'new-password'],
            ],
            'twoFactor' => ['isAvailable' => $twoFactor->isAvailable(), 'isOn' => $twoFactor->isOn(), 'left' => $twoFactor->isOn() ? $twoFactor->codesLeft() : 0],
            'devices' => Devices::all(),
        ]);
    }

    /**
     * Save the name and the email address
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function update(Request $request, string $team = ''): JsonResponse
    {
        $user = $this->user();

        return $this->attemptTo(function () use ($user, $request): array {
            $this->follow($user, fn() => (new Account($user))->updateProfile($this->input($request)));

            return ['message' => Words::of('Your profile is saved.'), 'url' => $this->desk->url('account')];
        });
    }

    /**
     * Save a new password
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function password(Request $request, string $team = ''): JsonResponse
    {
        $user = $this->user();

        return $this->attemptTo(function () use ($user, $request): array {
            $this->follow($user, fn() => (new Account($user))->updatePassword($this->input($request)));

            return ['message' => Words::of('Your password is changed. Your other devices are logged out.'), 'url' => $this->desk->url('account')];
        });
    }

    /**
     * Log out every device except this one
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function devices(Request $request, string $team = ''): JsonResponse
    {
        $user = $this->user();

        return $this->attemptTo(function () use ($user, $request): array {
            (new Account($user))->logoutOtherDevices($this->input($request)['password'] ?? null);

            return ['message' => Words::of('Your other devices are logged out.'), 'url' => $this->desk->url('account')];
        });
    }

    /**
     * Change two-factor authentication
     *
     * @param Request $request
     * @param string $step
     * @param string $team
     * @return JsonResponse
     */
    public function twoFactor(Request $request, string $step, string $team = ''): JsonResponse
    {
        $twoFactor = new TwoFactor($this->user());
        $input = $this->input($request);

        if (!$twoFactor->isAvailable() || !in_array($step, ['start', 'confirm', 'codes', 'disable'], true)) {
            abort(404, Words::of('This page does not exist.'));
        }

        return $this->attemptTo(function () use ($twoFactor, $step, $input): array {
            return match ($step) {
                'start' => $twoFactor->start($input['password'] ?? null),
                'confirm' => ['codes' => $twoFactor->confirm($input['code'] ?? null)],
                'codes' => ['codes' => $twoFactor->replaceCodes($input['password'] ?? null)],
                default => $this->disable($twoFactor, $input['password'] ?? null),
            };
        });
    }

    /**
     * Turn off two-factor authentication
     *
     * @param TwoFactor $twoFactor
     * @param mixed $password
     * @return array<string, string>
     */
    private function disable(TwoFactor $twoFactor, mixed $password): array
    {
        $twoFactor->disable($password);

        return ['message' => Words::of('Two-factor authentication is off.'), 'url' => $this->desk->url('account')];
    }

    /**
     * Change the account of a person and keep it in the history of the people in the panel
     *
     * @param Authable $user
     * @param \Closure(): mixed $change
     * @return void
     */
    private function follow(Authable $user, \Closure $change): void
    {
        $resource = array_find($this->desk->all(), static fn(Resource $resource): bool => $resource->entity() === $user::class);

        $resource === null ? $change() : app(Recorder::class)->follow($resource, $user, $change);
    }

    /**
     * Get the current user, who logged in to the application
     *
     * @return Authable
     */
    private function user(): Authable
    {
        $this->authorize();
        $user = Auth::user();

        if (Feature::Profile->isOn() && $user instanceof Authable) {
            return $user;
        }

        throw new HttpException(404, Words::of('This page does not exist.'));
    }
}
