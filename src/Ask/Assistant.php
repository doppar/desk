<?php

namespace Doppar\Desk\Ask;

use Closure;

final class Assistant
{
    private const AGENT = 'Doppar\\AI\\Agent';

    private ?Closure $using = null;

    /**
     * Answer with a function of your own instead of the agent in the settings
     *
     * @param Closure(string, string): string $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Determine if people can ask in their own words
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return $this->using !== null || ($this->setting('agent') !== '' && $this->setting('model') !== '');
    }

    /**
     * Get the answer to a question
     *
     * @param string $instructions
     * @param string $question
     * @return string
     */
    public function ask(string $instructions, string $question): string
    {
        if ($this->using !== null) {
            return (string) ($this->using)($instructions, $question);
        }

        $seconds = ini_set('default_socket_timeout', (string) max(1, (int) config('desk.ask.timeout', 20)));

        try {
            return $this->send($instructions, $question);
        } finally {
            if ($seconds !== false) {
                ini_set('default_socket_timeout', $seconds);
            }
        }
    }

    /**
     * Send a question to the agent in the settings
     *
     * @param string $instructions
     * @param string $question
     * @return string
     */
    private function send(string $instructions, string $question): string
    {
        $class = self::AGENT;

        if (!class_exists($class)) {
            throw new \LogicException('Asking in plain words needs an extra package. Run "composer require doppar/ai".');
        }

        $agent = $class::using($this->setting('agent'))
            ->withKey($this->setting('key'))
            ->model($this->setting('model'))
            ->withParams((array) config('desk.ask.params', []))
            ->system($instructions)
            ->prompt($question);

        if ($this->setting('host') !== '') {
            $agent->withHost($this->setting('host'));
        }

        return (string) $agent->send();
    }

    /**
     * Get a setting as text
     *
     * @param string $name
     * @return string
     */
    private function setting(string $name): string
    {
        $value = config("desk.ask.{$name}");

        return is_scalar($value) ? (string) $value : '';
    }
}
