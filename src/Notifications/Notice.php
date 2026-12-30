<?php

namespace Doppar\Desk\Notifications;

use Doppar\Notifier\Contracts\Notification;
use Doppar\Notifier\Supports\Facades\Notification as Notifier;

class Notice extends Notification
{
    protected string $text = '';

    protected string $tone = '';

    protected ?string $icon = null;

    protected ?string $url = null;

    protected string $linkText = '';

    /**
     * @param string $title
     */
    final public function __construct(protected string $title) {}

    /**
     * Create a message for the bell
     *
     * @param string $title
     * @return static
     */
    public static function make(string $title): static
    {
        return new static($title);
    }

    /**
     * Set the line under the title
     *
     * @param string $text
     * @return static
     */
    public function text(string $text): static
    {
        $this->text = $text;

        return $this;
    }

    /**
     * Say that something went well
     *
     * @return static
     */
    public function success(): static
    {
        return $this->tone('success');
    }

    /**
     * Give information
     *
     * @return static
     */
    public function info(): static
    {
        return $this->tone('info');
    }

    /**
     * Say that something needs attention
     *
     * @return static
     */
    public function warning(): static
    {
        return $this->tone('warning');
    }

    /**
     * Say that something went wrong
     *
     * @return static
     */
    public function danger(): static
    {
        return $this->tone('danger');
    }

    /**
     * Set the icon
     *
     * @param string $icon
     * @return static
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Set the page that opens on a click
     *
     * @param string $url
     * @param string $text
     * @return static
     */
    public function link(string $url, string $text = ''): static
    {
        $this->url = $url;
        $this->linkText = $text;

        return $this;
    }

    /**
     * Send the message now to one user or to many
     *
     * @param object|iterable<object> $users
     * @return void
     */
    public function sendTo(object|iterable $users): void
    {
        foreach (is_iterable($users) ? $users : [$users] as $user) {
            Notifier::to($user)->sendNow($this);
        }
    }

    /**
     * Define the notification channels
     *
     * @param mixed $notifiable
     * @return list<string>
     */
    public function channels($notifiable): array
    {
        return ['database'];
    }

    /**
     * Define the notification content
     *
     * @param mixed $notifiable
     * @return array<string, string>
     */
    public function content($notifiable): array
    {
        return array_filter([
            'title' => $this->title,
            'message' => $this->text,
            'tone' => $this->tone,
            'icon' => (string) $this->icon,
            'action_url' => (string) $this->url,
            'action_text' => $this->linkText,
        ], static fn(string $value): bool => $value !== '');
    }

    /**
     * Set the color
     *
     * @param string $tone
     * @return static
     */
    private function tone(string $tone): static
    {
        $this->tone = $tone;

        return $this;
    }
}
