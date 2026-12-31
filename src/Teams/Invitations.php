<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Account\InvalidInput;
use Doppar\Desk\Account\LinkMail;
use Doppar\Desk\Account\Throttle;
use Doppar\Desk\Account\Users;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;

final class Invitations
{
    public const PATH = 'invitation';

    private const DAYS = 7;

    private const SENT = 20;

    /**
     * @param Teams $teams
     * @param Members $members
     * @param Roles $roles
     * @param Access $access
     * @param Switcher $switcher
     */
    public function __construct(
        private readonly Teams $teams,
        private readonly Members $members,
        private readonly Roles $roles,
        private readonly Access $access,
        private readonly Switcher $switcher,
    ) {}

    /**
     * Invite somebody to the company that is open, and get the message to show
     *
     * @param string $email
     * @param list<int> $roles
     * @return string
     */
    public function send(string $email, array $roles): string
    {
        $email = Users::normalize($email);
        $team = $this->teams->key();

        if ($this->members->has(Users::findBy($email), $this->teams->current())) {
            throw new InvalidInput(['email' => Words::of('This person is a member already.')]);
        }

        $this->count();
        Invitation::query()->where('team_id', $team)->where('email', $email)->delete();
        $invitation = Invitation::create([
            'team_id' => $team,
            'email' => $email,
            'roles' => Json::encode($roles),
            'token' => '',
            'invited_by' => mb_substr($this->access->userName(), 0, 255),
            'expires_at' => date('Y-m-d H:i:s'),
        ]);
        $this->deliver($invitation);

        return Words::of('We sent an invitation to :email.', ['email' => $email]);
    }

    /**
     * Send an invitation again, with a new link
     *
     * @param Invitation $invitation
     * @return void
     */
    public function resend(Invitation $invitation): void
    {
        $this->count();
        $this->deliver($invitation);
    }

    /**
     * Find the invitation of a link that still works
     *
     * @param string $id
     * @param string $token
     * @return Invitation|null
     */
    public function find(string $id, string $token): ?Invitation
    {
        $invitation = preg_match('/^[1-9]\d{0,17}$/D', $id) === 1 ? Invitation::query()->where('id', (int) $id)->first() : null;

        return $invitation instanceof Invitation
            && hash_equals((string) $invitation->token, hash('sha256', $token))
            && !$invitation->isExpired()
            && $this->teamOf($invitation) !== null
            ? $invitation
            : null;
    }

    /**
     * Get the company of an invitation
     *
     * @param Invitation $invitation
     * @return Model|null
     */
    public function teamOf(Invitation $invitation): ?Model
    {
        return $this->teams->findByKey((string) $invitation->team_id);
    }

    /**
     * Bring somebody into the company that invited them, and get the address to continue on
     *
     * @param Invitation $invitation
     * @param Model $user
     * @return string
     */
    public function accept(Invitation $invitation, Model $user): string
    {
        $team = $this->teamOf($invitation) ?? throw new InvalidInput(['email' => Words::of('This invitation does not work any more.')]);

        (new Database($invitation->getConnectionName()))->transaction(function () use ($invitation, $team, $user): void {
            $held = $this->teams->within($team, fn(): array => array_keys($this->roles->here($user)));
            $given = array_intersect($invitation->roleIds(), array_keys($this->roles->all()));
            $this->members->add($team, $user, $this->roles->isActive() ? array_values(array_unique([...$held, ...$given])) : null);
            $invitation->delete();
        });

        return app(DeskManager::class)->teamUrl($team);
    }

    /**
     * Give an invitation a new link and mail it
     *
     * @param Invitation $invitation
     * @return void
     */
    private function deliver(Invitation $invitation): void
    {
        $token = bin2hex(random_bytes(20));
        $invitation->token = hash('sha256', $token);
        $invitation->expires_at = date('Y-m-d H:i:s', time() + self::DAYS * 86400);
        $invitation->save();

        $team = $this->switcher->nameOf($this->teams->opened());
        $email = (string) $invitation->email;
        $url = rtrim((string) config('app.url'), '/') . app(DeskManager::class)->url(self::PATH . "/{$invitation->getKey()}/{$token}");

        $isSent = LinkMail::to(
            $email,
            $email,
            Words::of('You are invited to :team', ['team' => $team]),
            Words::of(':name invited you to work together in :team.', ['name' => (string) $invitation->invited_by, 'team' => $team]),
            Words::of('Open the invitation'),
            $url,
            Words::count(self::DAYS, 'This link works for :count day. If you did not expect this, you can ignore it.', 'This link works for :count days. If you did not expect this, you can ignore it.'),
        );

        if (!$isSent) {
            throw new \RuntimeException(Words::of('The email could not be sent. Check the mail settings of your application, and try it again.'));
        }
    }

    /**
     * Count an invitation, so that nobody can fill the mailbox of others
     *
     * @return void
     */
    private function count(): void
    {
        $throttle = new Throttle('invite:' . $this->access->userId(), 'email', self::SENT);
        $throttle->ensureAllowed();
        $throttle->hit();
    }
}
