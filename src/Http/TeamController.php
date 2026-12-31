<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Account\EmailVerification;
use Doppar\Desk\Account\Feature;
use Doppar\Desk\Account\Input;
use Doppar\Desk\Account\Login;
use Doppar\Desk\Account\Registration;
use Doppar\Desk\Account\Throttle;
use Doppar\Desk\Account\Users;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\Invitation;
use Doppar\Desk\Teams\Invitations;
use Doppar\Desk\Teams\Switcher;
use Phaseolies\Auth\Authable;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\RedirectResponse;

class TeamController extends Controller
{
    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param Switcher $switcher
     * @param Boundary $boundary
     * @param Invitations $invitations
     */
    public function __construct(
        DeskManager $desk,
        Access $access,
        protected readonly Switcher $switcher,
        protected readonly Boundary $boundary,
        protected readonly Invitations $invitations,
    ) {
        parent::__construct($desk, $access);
    }

    /**
     * List the companies to switch to
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function index(Request $request, string $team = ''): JsonResponse
    {
        $this->authorize();

        return $this->json($this->switcher->find(mb_substr($this->text($request, 'search'), 0, 200)));
    }

    /**
     * Show the form that creates a company, or say that somebody has to be invited first
     *
     * @return Response|RedirectResponse
     */
    public function create(): Response|RedirectResponse
    {
        $this->admit();
        $mayCreate = $this->access->mayCreateTeam();
        $home = $this->switcher->home(null);

        if (!$mayCreate && $home !== null) {
            return redirect($this->desk->teamUrl($home));
        }

        $noun = Words::inside($this->boundary->noun());

        return $this->screen($mayCreate ? Words::of('New :name', ['name' => $noun]) : Words::of('You are not in a :name yet', ['name' => $noun]), [
            'text' => $mayCreate ? Words::of('Give it a name. You can change it later.') : Words::of('Ask somebody who works there to invite you by email.'),
            'fields' => $mayCreate ? [['name' => 'name', 'label' => Words::of('Name'), 'type' => 'text', 'complete' => 'organization']] : [],
            'button' => $mayCreate ? Words::of('Create') : '',
            'links' => $home === null ? [] : [['', Words::of('Back'), '']],
            'canLogOut' => $home === null,
        ]);
    }

    /**
     * Create a company
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $this->admit();

        if (!$this->access->mayCreateTeam()) {
            throw HttpException::fromStatusCode(403, Words::of('You cannot do this.'));
        }

        return $this->attemptTo(function () use ($request): array {
            $data = Input::check($this->input($request), ['name' => 'required|max:255']);
            Throttle::visitor('new-team', 'name', 10);

            return ['url' => $this->desk->teamUrl($this->switcher->create($data['name']))];
        });
    }

    /**
     * Show an invitation
     *
     * @param Request $request
     * @param string $id
     * @param string $token
     * @return Response|RedirectResponse
     */
    public function invitation(Request $request, string $id, string $token): Response|RedirectResponse
    {
        $invitation = $this->invitations->find($id, $token);

        if ($invitation === null) {
            return $this->screen(Words::of('This invitation does not work any more'), [
                'text' => Words::of('It was used, cancelled or is too old. Ask for a new one.'),
                'fields' => [],
                'button' => '',
                'links' => [['', Words::of('Continue'), '']],
            ]);
        }

        $email = (string) $invitation->email;
        $title = Words::of('Join :team', ['team' => $this->switcher->nameOf($this->invitations->teamOf($invitation) ?? throw new \LogicException('The invitation has no company.'))]);
        $user = $this->access->user();

        if ($user !== null) {
            return $this->isFor($invitation, $user)
                ? $this->screen($title, ['text' => Words::of(':name invited you.', ['name' => (string) $invitation->invited_by]), 'fields' => [], 'button' => Words::of('Join'), 'links' => []])
                : $this->screen($title, [
                    'text' => Words::of('This invitation is for :email. Log out first, and open the link again.', ['email' => $email]),
                    'fields' => [],
                    'button' => '',
                    'links' => [],
                    'canLogOut' => true,
                ]);
        }

        if (!Feature::Login->isOn()) {
            return $this->screen($title, ['text' => Words::of('Log in as :email first, and open the link again.', ['email' => $email]), 'fields' => [], 'button' => '', 'links' => []]);
        }

        if (Users::findBy($email) !== null) {
            session()->put(Login::INTENDED, $request->getRequestUri());
            session()->put('desk.notice', Words::of('Log in as :email to accept the invitation.', ['email' => $email]));

            return redirect($this->desk->url('login'));
        }

        return $this->screen($title, [
            'text' => Words::of('Create an account for :email to continue.', ['email' => $email]),
            'fields' => [
                ['name' => 'username', 'label' => '', 'type' => 'hidden', 'value' => $email],
                ['name' => 'name', 'label' => Words::of('Name'), 'type' => 'text', 'complete' => 'name'],
                ['name' => 'password', 'label' => Words::of('Password'), 'type' => 'password', 'complete' => 'new-password'],
                ['name' => 'password_confirmation', 'label' => Words::of('Password again'), 'type' => 'password', 'complete' => 'new-password'],
            ],
            'button' => Words::of('Create account'),
            'links' => [],
        ]);
    }

    /**
     * Accept an invitation, with a new account when there is none for the address
     *
     * @param Request $request
     * @param string $id
     * @param string $token
     * @return JsonResponse
     */
    public function join(Request $request, string $id, string $token): JsonResponse
    {
        return $this->attemptTo(function () use ($request, $id, $token): array {
            $invitation = $this->invitations->find($id, $token) ?? throw HttpException::fromStatusCode(404, Words::of('This invitation does not work any more'));
            $user = $this->access->user();

            if ($user instanceof Authable && $this->isFor($invitation, $user)) {
                EmailVerification::confirm($user);

                return ['url' => $this->invitations->accept($invitation, $user)];
            }

            if ($user !== null || !Feature::Login->isOn() || Users::findBy((string) $invitation->email) !== null) {
                throw HttpException::fromStatusCode(403, Words::of('Log in as :email first, and open the link again.', ['email' => (string) $invitation->email]));
            }

            return ['url' => app(Registration::class)->accept(
                $this->input($request),
                (string) $invitation->email,
                fn(Authable $created): string => $this->invitations->accept($invitation, $created)
            )];
        });
    }

    /**
     * Determine if an invitation was sent to a user
     *
     * @param Invitation $invitation
     * @param object $user
     * @return bool
     */
    private function isFor(Invitation $invitation, object $user): bool
    {
        return $user instanceof Authable && Users::normalize((string) $user->email) === (string) $invitation->email;
    }
}
