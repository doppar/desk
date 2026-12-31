<?php

namespace Doppar\Desk\Tests;

use Closure;
use Doppar\Desk\Account\Account;
use Doppar\Desk\Account\Devices;
use Doppar\Desk\Account\EmailVerification;
use Doppar\Desk\Account\Feature;
use Doppar\Desk\Account\InvalidInput;
use Doppar\Desk\Account\Login;
use Doppar\Desk\Account\PasswordReset;
use Doppar\Desk\Account\Registration;
use Doppar\Desk\Account\Totp;
use Doppar\Desk\Account\TwoFactor;
use Doppar\Desk\Account\UserResource;
use Doppar\Desk\Account\Users;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Http\AccountController;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Member;
use Doppar\Desk\Tests\Support\PeopleResource;
use PHPUnit\Framework\Attributes\DataProvider;
use Phaseolies\Auth\ActorManager;
use Phaseolies\Auth\Security\PasswordHashing;
use Phaseolies\Cache\CacheStore;
use Phaseolies\Cache\RateLimiter;
use Phaseolies\Config\Config;
use Phaseolies\Http\Request;
use Phaseolies\Session\SessionManager;
use Phaseolies\Session\Stores\ArrayStore;
use Phaseolies\Support\CookieJar;
use Phaseolies\Support\Encryption;
use Phaseolies\Support\Facades\Auth;
use Phaseolies\Support\Mail\Contracts\MailInterface;
use Phaseolies\Support\Mail\MailService;
use Phaseolies\Support\Session;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class AccountTest extends TestCase
{
    private const PASSWORD = 'correct horse';

    private object $mailbox;

    private ?string $usualKey = null;

    protected function settings(): array
    {
        return [
            'app' => ['name' => 'Example', 'env' => 'testing'],
            'hashing' => ['driver' => 'bcrypt', 'bcrypt' => ['rounds' => 4]],
            'auth' => ['default' => 'web', 'actors' => ['web' => ['model' => Member::class, 'session_key' => 'user_id']]],
            'mail' => ['from' => ['address' => 'desk@example.com', 'name' => 'Example']],
            'desk' => ['account' => ['registration' => true]],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->usualKey = $_ENV['APP_KEY'] ?? null;
        $_ENV['APP_KEY'] = 'base64:' . base64_encode(str_repeat('k', 32));

        $this->mailbox = new class extends AbstractTransport {
            /** @var list<string> */
            public array $messages = [];

            protected function doSend(SentMessage $message): void
            {
                $this->messages[] = quoted_printable_decode($message->toString());
            }

            public function __toString(): string
            {
                return 'mailbox://';
            }
        };

        $this->container->singleton('hash', PasswordHashing::class);
        $this->container->singleton('crypt', Encryption::class);
        $this->container->singleton('cookie', CookieJar::class);
        $this->container->singleton('auth', ActorManager::class);
        $this->container->instance(RateLimiter::class, new RateLimiter(new CacheStore(new ArrayAdapter())));
        $mail = (new MailService())->driver($this->mailbox);
        $this->container->instance('mail', $mail);
        $this->container->instance(MailInterface::class, $mail);

        $store = new ArrayStore();
        SessionManager::useStore($store);
        $session = new Session($store, SessionManager::normalize(['cookie' => 'desk_test', 'lottery' => [0, 100]]));
        $this->container->instance('session', $session);
        request()->session = $session;
        $session->attach(request());

        $this->guard->resolveUserUsing(static fn(): ?object => Auth::user());
        $this->guard->define('viewDesk', static fn(object $user): bool => !str_contains($user->email, 'noaccess'));
    }

    protected function tearDown(): void
    {
        SessionManager::useStore(null);
        $_ENV['APP_KEY'] = $this->usualKey;

        parent::tearDown();
    }

    protected function createTables(): void
    {
        parent::createTables();

        $key = match ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };
        $this->pdo->exec('DROP TABLE IF EXISTS members');
        $this->pdo->exec(
            "CREATE TABLE members (id {$key}, name VARCHAR(255), email VARCHAR(191) UNIQUE, password VARCHAR(255), "
                . 'remember_token VARCHAR(255) NULL, two_factor_secret TEXT NULL, two_factor_recovery_codes TEXT NULL, email_verified_at TIMESTAMP NULL)'
        );
    }

    public function test_people_log_in_and_come_back_to_the_page_they_wanted(): void
    {
        $this->member();
        session()->put(Login::INTENDED, '/desk/articles?page=2');

        $this->assertSame('/desk/articles?page=2', $this->login());
        $this->assertTrue(Auth::check());

        $this->leave();
        $this->assertSame('/desk', $this->login(email: ' SAM@example.com '));
    }

    public function test_wrong_details_get_the_same_answer(): void
    {
        $this->member();
        $expected = ['email' => 'The email address or password is not correct.'];

        $this->assertSame($expected, $this->errors(fn() => $this->login(password: 'wrong')));
        $this->assertSame($expected, $this->errors(fn() => $this->login('nobody@example.com')));
        $this->assertSame($expected, $this->errors(fn() => $this->login(password: self::PASSWORD . ' ')));
        $this->assertFalse(Auth::check());
    }

    public function test_missing_and_odd_input_is_refused(): void
    {
        $login = app(Login::class);

        $this->assertSame(['email', 'password'], array_keys($this->errors(fn() => $login->attempt([]))));
        $this->assertSame(['email', 'password'], array_keys($this->errors(fn() => $login->attempt(['email' => ['a'], 'password' => ['b']]))));
    }

    public function test_guessing_a_password_is_slowed_down(): void
    {
        $this->member();

        for ($i = 0; $i < 5; $i++) {
            $this->errors(fn() => $this->login(password: 'wrong'));
        }

        $this->assertStringStartsWith('Too many attempts', $this->errors(fn() => $this->login())['email']);
        $this->assertFalse(Auth::check());
    }

    public function test_an_account_without_access_is_logged_out_again(): void
    {
        $this->member('noaccess@example.com');

        $this->assertSame(['email' => 'This account does not have access to this panel.'], $this->errors(fn() => $this->login('noaccess@example.com')));
        $this->assertFalse(Auth::check());
    }

    public function test_two_factor_asks_for_a_code_and_takes_it_once(): void
    {
        $member = $this->member();
        [$secret, $codes] = $this->turnOnTwoFactor($member);
        $code = Totp::at($secret, intdiv(time(), 30) + 1);

        $this->assertCount(8, $codes);
        $this->assertSame('/desk/two-factor', $this->login());
        $this->assertFalse(Auth::check());
        $this->assertSame(['code' => 'That code is not correct.'], $this->errors(fn() => app(Login::class)->complete(['code' => '000000x'])));
        $this->assertSame('/desk', app(Login::class)->complete(['code' => substr($code, 0, 3) . ' ' . substr($code, 3)]));
        $this->assertTrue(Auth::check());

        $this->leave();
        $this->login();
        $this->assertSame(['code' => 'That code is not correct.'], $this->errors(fn() => app(Login::class)->complete(['code' => $code])));
    }

    public function test_the_code_of_the_setup_cannot_log_anybody_in(): void
    {
        $member = $this->member();
        $step = intdiv(time(), 30);
        [$secret] = $this->turnOnTwoFactor($member, $step);

        $this->login();
        $this->assertSame(['code'], array_keys($this->errors(fn() => app(Login::class)->complete(['code' => Totp::at($secret, $step)]))));
    }

    public function test_a_recovery_code_works_once(): void
    {
        [, $codes] = $this->turnOnTwoFactor($this->member());
        $answer = ['code' => strtolower(substr($codes[0], 0, 5) . '-' . substr($codes[0], 5)), 'recovery' => '1'];

        $this->login();
        $this->assertSame('/desk', app(Login::class)->complete($answer));
        $this->assertSame(7, (new TwoFactor($this->find()))->codesLeft());

        $this->leave();
        $this->login();
        $this->assertSame(['code'], array_keys($this->errors(fn() => app(Login::class)->complete($answer))));
    }

    public function test_two_requests_cannot_share_a_recovery_code(): void
    {
        [, $codes] = $this->turnOnTwoFactor($this->member());
        [$first, $second] = [new TwoFactor($this->find()), new TwoFactor($this->find())];

        $this->assertTrue($first->acceptRecovery($codes[0]));
        $this->assertFalse($second->acceptRecovery($codes[0]));
    }

    public function test_the_second_step_expires(): void
    {
        $this->turnOnTwoFactor($this->member());
        $this->login();
        session()->put('desk.two_factor_expires', time() - 1);

        $this->assertNull(app(Login::class)->pendingUser());
        $this->assertSame('/desk/login', app(Login::class)->complete(['code' => '123456']));
    }

    public function test_two_factor_needs_the_password_to_change(): void
    {
        [, $codes] = $this->turnOnTwoFactor($this->member());
        $twoFactor = new TwoFactor($this->find());

        foreach ([$twoFactor->replaceCodes(...), $twoFactor->disable(...), $twoFactor->start(...)] as $action) {
            $this->assertSame(['password' => 'The password is not correct.'], $this->errors(fn() => $action('wrong')));
        }

        $this->assertSame([], array_intersect($codes, $twoFactor->replaceCodes(self::PASSWORD)));

        $twoFactor->disable(self::PASSWORD);
        $this->assertFalse((new TwoFactor($this->find()))->isOn());
        $this->assertSame('/desk', $this->login());
    }

    public function test_a_forgotten_password_is_replaced_through_a_link_that_works_once(): void
    {
        $this->member();
        $answer = PasswordReset::request(['email' => 'Sam@example.com']);

        $this->assertSame($answer, PasswordReset::request(['email' => 'nobody@example.com']));
        $this->assertCount(1, $this->mailbox->messages);

        $link = $this->link('reset-password');
        $input = ['password' => 'another password', 'password_confirmation' => 'another password'];

        $this->assertNotNull(PasswordReset::user(...$link));
        PasswordReset::complete(...[...$link, $input]);

        $this->assertNull(PasswordReset::user(...$link));
        $this->assertSame(['password'], array_keys($this->errors(fn() => PasswordReset::complete(...[...$link, $input]))));
        $this->assertSame('/desk', $this->login(password: 'another password'));
    }

    public function test_a_changed_link_is_refused(): void
    {
        $this->member();
        $this->member('ann@example.com');
        PasswordReset::request(['email' => 'sam@example.com']);
        [$id, $expires, $signature] = $this->link('reset-password');

        $this->assertNull(PasswordReset::user('2', $expires, $signature));
        $this->assertNull(PasswordReset::user($id, (string) ((int) $expires + 60), $signature));
        $this->assertNull(PasswordReset::user($id, $expires, strrev($signature)));
        $this->assertFalse(EmailVerification::verify($id, $expires, $signature));
    }

    public function test_reset_emails_are_not_sent_again_and_again(): void
    {
        $this->member();
        PasswordReset::request(['email' => 'sam@example.com']);
        PasswordReset::request(['email' => 'sam@example.com']);

        $this->assertCount(1, $this->mailbox->messages);
    }

    public function test_new_people_register(): void
    {
        $this->assertSame('/desk', $this->register('Ann@Example.com'));
        $this->assertSame('ann@example.com', Auth::user()->email);
        $this->assertNotSame(self::PASSWORD, Auth::user()->password);

        $this->leave();
        $this->assertSame(['email'], array_keys($this->errors(fn() => $this->register('ann@example.com'))));
        $this->assertNull($this->register('noaccess@example.com'));
        $this->assertFalse(Auth::check());
    }

    public function test_registration_cannot_set_other_columns(): void
    {
        $this->register('ann@example.com', ['id' => 50, 'email_verified_at' => '2026-01-01 00:00:00']);

        $this->assertNotSame(50, (int) Auth::user()->id);
        $this->assertNull($this->find('ann@example.com')->email_verified_at);
    }

    public function test_a_new_address_is_confirmed_first(): void
    {
        $this->configure('verify_email', true);

        $this->assertSame('/desk/verify-email', $this->register('ann@example.com'));
        $this->assertFalse(app(Access::class)->canOpen());

        $this->assertTrue(EmailVerification::verify(...$this->link('verify-email')));
        Auth::forgetActors();
        $this->assertFalse(EmailVerification::isPending($this->find('ann@example.com')));
    }

    public function test_changing_the_address_needs_the_password_and_a_new_confirmation(): void
    {
        $this->configure('verify_email', true);
        $this->member();
        $this->member('ann@example.com');
        EmailVerification::confirm($this->find());
        $account = new Account($this->find());

        $this->assertSame(['current_password'], array_keys($this->errors(fn() => $account->updateProfile(['name' => 'Sam', 'email' => 'new@example.com']))));
        $this->assertSame(['email'], array_keys($this->errors(fn() => $account->updateProfile(['name' => 'Sam', 'email' => 'ANN@example.com', 'current_password' => self::PASSWORD]))));

        $account->updateProfile(['name' => 'Sam', 'email' => 'New@example.com', 'current_password' => self::PASSWORD]);

        $this->assertTrue(EmailVerification::isPending($this->find('new@example.com')));
        $this->assertCount(1, $this->mailbox->messages);
    }

    public function test_the_name_changes_without_the_password(): void
    {
        $this->member();
        (new Account($this->find()))->updateProfile(['name' => '  Sam Smith ', 'email' => 'sam@example.com', 'password' => 'ignored']);

        $this->assertSame('Sam Smith', $this->find()->name);
        $this->assertSame('/desk', $this->login());
    }

    public function test_a_new_password_is_checked(): void
    {
        $this->member();
        $this->login();
        $account = new Account(Auth::user());
        $change = fn(string $current, string $new, string $again) => fn() => $account->updatePassword(['current_password' => $current, 'password' => $new, 'password_confirmation' => $again]);

        $this->assertSame(['current_password'], array_keys($this->errors($change('wrong', 'new password', 'new password'))));
        $this->assertSame(['password'], array_keys($this->errors($change(self::PASSWORD, 'short', 'short'))));
        $this->assertSame(['password_confirmation'], array_keys($this->errors($change(self::PASSWORD, 'new password', 'other'))));

        $change(self::PASSWORD, 'new password', 'new password')();
        $this->leave();
        $this->assertSame('/desk', $this->login(password: 'new password'));
    }

    public function test_people_who_change_their_own_account_are_in_the_history(): void
    {
        $member = $this->member();
        $this->login();
        $controller = new AccountController(app(DeskManager::class), app(Access::class));
        $send = static fn(string $method, array $body): int => $controller->{$method}(new Request([], [], [], [], [], [], (string) json_encode($body)))->getStatusCode();

        $this->assertSame(200, $send('update', ['name' => 'Sam Smith', 'email' => 'sam@example.com']));
        $this->assertSame(422, $send('update', ['name' => '', 'email' => 'sam@example.com']));
        $this->assertSame(200, $send('password', ['current_password' => self::PASSWORD, 'password' => 'new password', 'password_confirmation' => 'new password']));

        $this->assertSame([
            ['updated', '', ['name' => ['from' => 'Sam Jones', 'to' => 'Sam Smith']]],
            ['updated', '', ['password' => ['secret' => true]]],
        ], $this->changesOf('users', $member->id));
    }

    public function test_features_are_switched_in_the_config_file(): void
    {
        $this->assertTrue(Feature::PasswordReset->isOn());
        $this->assertFalse(Feature::EmailVerification->isOn());

        $this->configure('login', false);

        $this->assertFalse(Feature::PasswordReset->isOn());
        $this->assertFalse(Feature::Registration->isOn());
        $this->assertTrue(Feature::Profile->isOn());
    }

    #[DataProvider('agents')]
    public function test_devices_have_readable_names(string $agent, string $name, bool $isMobile): void
    {
        $device = Devices::describe($agent, '203.0.113.10');

        $this->assertSame([$name, $isMobile], [$device['name'], $device['isMobile']]);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function agents(): array
    {
        return [
            'edge' => ['Mozilla/5.0 (Windows NT 10.0) Chrome/140 Safari/537 Edg/140', 'Edge on Windows', false],
            'iphone' => ['Mozilla/5.0 (iPhone; like Mac OS X) Mobile Safari/604', 'Safari on iPhone', true],
            'android' => ['Mozilla/5.0 (Linux; Android 16) Chrome/140 Mobile', 'Chrome on Android', true],
            'empty' => ['', 'Unknown browser on an unknown system', false],
        ];
    }

    public function test_the_menu_follows_the_order_of_the_groups(): void
    {
        $this->member();
        $this->login();
        $desk = app(DeskManager::class)->resources([PeopleResource::class]);

        $this->assertSame('Library', array_key_first(array_diff_key($desk->menu(), ['' => true, 'System users' => true])));
        $this->assertSame('folder', $desk->groupIcon('System users'));

        Config::set('desk.groups', ['Unused' => 'key', 'System users' => 'users', 'Library' => 'file']);
        $this->assertSame(['', 'System users', 'Library'], array_keys($desk->menu()));
        $this->assertSame('users', $desk->groupIcon('System users'));

        Config::set('desk.groups', null);
        Config::set('desk.groups', ['Library' => 'file', 'System users' => 'users']);
        $this->assertSame(['', 'Library', 'System users'], array_keys($desk->menu()));
    }

    public function test_a_new_installation_has_a_page_for_its_users(): void
    {
        $member = $this->member();
        $this->member('ann@example.com');
        $this->login();
        $desk = new DeskManager(app(Access::class));
        $users = $desk->find('users');

        $this->assertInstanceOf(UserResource::class, $users);
        $this->assertSame(['System users', 'Library'], array_keys($desk->menu()));
        $this->assertFalse($desk->hasOwnResources());
        $this->assertSame(['name', 'email'], array_keys($users->getGrid()->getColumns()));

        $delete = $users->getGrid()->getActions()['delete'];
        $this->assertFalse($delete->isVisibleFor($member));
        $this->assertTrue($delete->isVisibleFor($this->find('ann@example.com')));

        (new FormWriter($users->getForm()))->save($users->newRecord(), ['name' => 'Joe', 'email' => 'joe@example.com', 'password' => self::PASSWORD]);
        $this->leave();
        $this->login('joe@example.com');
        $this->assertSame('Joe', app(Access::class)->userName());
    }

    public function test_the_panel_has_a_name_of_its_own(): void
    {
        $desk = app(DeskManager::class);
        $this->assertSame('Doppar Desk', $desk->getBrand());

        Config::set('desk.brand', 'Newsroom');
        $this->assertSame('Newsroom', $desk->getBrand());
        $this->assertSame('Shop', $desk->brand('Shop')->getBrand());
    }

    public function test_the_page_for_users_makes_way_for_the_application(): void
    {
        $this->member();
        $this->login();
        $own = new class () extends UserResource {
            protected ?string $slug = 'team';
        };
        $desk = (new DeskManager(app(Access::class)))->resources([$own::class]);

        $this->assertSame(['team', 'roles', 'media', 'activity'], array_keys($desk->all()));
        $this->assertTrue($desk->hasOwnResources());

        Config::set('desk.users', false);
        $this->assertSame(['roles', 'media', 'activity'], array_keys((new DeskManager(app(Access::class)))->all()));
    }

    private function member(string $email = 'sam@example.com'): Member
    {
        Member::create(['name' => 'Sam Jones', 'email' => $email, 'password' => app('hash')->make(self::PASSWORD)]);

        return $this->find($email);
    }

    private function find(string $email = 'sam@example.com'): Member
    {
        $member = Users::findBy($email);
        $this->assertInstanceOf(Member::class, $member);

        return $member;
    }

    private function login(string $email = 'sam@example.com', string $password = self::PASSWORD): string
    {
        return app(Login::class)->attempt(['email' => $email, 'password' => $password]);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function register(string $email, array $extra = []): ?string
    {
        return app(Registration::class)->register(['name' => 'Ann', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD] + $extra);
    }

    private function leave(): void
    {
        Auth::logout();
        Auth::forgetActors();
        session()->flush();
    }

    /**
     * @return array{string, list<string>}
     */
    private function turnOnTwoFactor(Member $member, ?int $step = null): array
    {
        $twoFactor = new TwoFactor($member);
        $secret = str_replace(' ', '', $twoFactor->start(self::PASSWORD)['secret']);

        return [$secret, $twoFactor->confirm(Totp::at($secret, $step ?? intdiv(time(), 30)))];
    }

    /**
     * @return array{string, string, string}
     */
    private function link(string $page): array
    {
        $this->assertNotSame([], $this->mailbox->messages);
        $found = preg_match("#https://example\\.com/desk/{$page}/([^/\\s]+)/(\\d+)/([0-9a-f]+)#", (string) end($this->mailbox->messages), $match);
        $this->assertSame(1, $found);

        return [$match[1], $match[2], $match[3]];
    }

    private function configure(string $feature, bool $isOn): void
    {
        Config::set("desk.account.{$feature}", $isOn);
    }

    /**
     * @return array<string, string>
     */
    private function errors(Closure $action): array
    {
        try {
            $action();
        } catch (InvalidInput $exception) {
            return $exception->errors;
        }

        $this->fail('The input was accepted.');
    }
}
