<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\Account\Users;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Database\Database;
use Phaseolies\Support\Facades\Schema;

class MakeAdministratorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'desk:admin {email}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Make a user an administrator of Desk, and turn on roles';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $roles = app(Roles::class);
            $argument = $this->argument('email');
            $email = is_string($argument) ? $argument : '';

            if (!$roles->isOn()) {
                $this->displayError('Roles are turned off. Set "roles" to true in config/desk.php first.');

                return Command::FAILURE;
            }

            if (!Schema::hasTable((new Role())->getTable())) {
                $this->displayError('The tables for roles are missing. Run "php pool migrate" first.');

                return Command::FAILURE;
            }

            $user = $email === '' ? null : Users::findBy($email);

            if ($user === null) {
                $this->displayError("There is no user with the email address [{$email}].");

                return Command::FAILURE;
            }

            $isFirst = !$roles->isActive();
            (new Database((new Role())->getConnectionName()))->transaction(static fn() => $roles->promote($user));
            $this->displaySuccess("{$email} is an administrator of Desk");

            if ($isFirst) {
                $this->line('<fg=yellow>Roles count from now on.</> People without a role see an empty panel until you give them one.');
            }

            return Command::SUCCESS;
        });
    }
}
