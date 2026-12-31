<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Support\Languages;
use Phaseolies\Auth\Authable;
use Phaseolies\Support\Facades\Log;
use Phaseolies\Support\Facades\Mail;
use Phaseolies\Support\Mail\Mailable;

final class LinkMail extends Mailable
{
    /**
     * @param string $name
     * @param string $subject
     * @param string $intro
     * @param string $button
     * @param string $url
     * @param string $note
     */
    public function __construct(string $name, string $subject, string $intro, string $button, string $url, string $note)
    {
        $this->subject = $subject;

        $hello = Words::of('Hello :name,', ['name' => $name]);
        $direction = app(Languages::class)->isRightToLeft() ? 'rtl' : 'ltr';

        $this->text("{$hello}\n\n{$intro}\n\n{$button}: {$url}\n\n{$note}\n");
        $this->html(sprintf(
            '<div dir="%s" style="font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#171717">'
                . '<p>%s</p><p>%s</p>'
                . '<p><a href="%s" style="display:inline-block;padding:10px 18px;border-radius:8px;background:#4b4dd4;color:#ffffff;text-decoration:none">%s</a></p>'
                . '<p style="color:#737373">%s</p></div>',
            ...array_map(Text::escape(...), [$direction, $hello, $intro, $url, $button, $note]),
        ));
    }

    /**
     * Send a link to a user
     *
     * @param Authable $user
     * @param string $subject
     * @param string $intro
     * @param string $button
     * @param string $url
     * @param string $note
     * @return void
     */
    public static function deliver(Authable $user, string $subject, string $intro, string $button, string $url, string $note): void
    {
        self::to((string) $user->email, Text::plain($user->name ?? $user->email), $subject, $intro, $button, $url, $note);
    }

    /**
     * Send a link to somebody who may have no account yet, and tell if the mail server took it
     *
     * @param string $email
     * @param string $name
     * @param string $subject
     * @param string $intro
     * @param string $button
     * @param string $url
     * @param string $note
     * @return bool
     */
    public static function to(string $email, string $name, string $subject, string $intro, string $button, string $url, string $note): bool
    {
        try {
            Mail::to($email, $name)->send(new self($name, $subject, $intro, $button, $url, $note));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Email not sent: ' . $exception->getMessage());

            if (config('app.env') === 'local') {
                Log::info("{$button}: {$url}");
            }

            return false;
        }
    }
}
