<?php

namespace Doppar\Desk\Notifications;

use Carbon\Carbon;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Notifier\Models\DatabaseNotification;
use Doppar\Notifier\Support\Notifiables;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Schema;

class Inbox
{
    private const PAGE = 20;

    private const MOST = 100;

    private const TONES = ['success', 'info', 'warning', 'danger'];

    /**
     * @param Access $access
     */
    public function __construct(protected readonly Access $access) {}

    /**
     * Determine if the current user has a bell
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return (bool) config('desk.notifications.bell', true) && $this->user() !== null;
    }

    /**
     * Describe what is new, with the messages that came after one the browser knows
     *
     * @param int|null $since
     * @return array{isReady: bool, unread: int, latest: int, fresh: list<array{title: string, tone: string}>}
     */
    public function state(?int $since = null): array
    {
        try {
            $ids = $this->unread()->select('id')->orderBy('id', 'DESC')->limit(self::MOST)->get()->all();
            $latest = $ids === [] ? 0 : (int) array_first($ids)->id;
            $fresh = $since === null || $latest <= $since
                ? []
                : $this->unread()->where('id', '>', $since)->orderBy('id', 'DESC')->limit(3)->get()->all();
        } catch (\PDOException $exception) {
            if (Schema::hasTable((new DatabaseNotification())->getTable())) {
                throw $exception;
            }

            return ['isReady' => false, 'unread' => 0, 'latest' => 0, 'fresh' => []];
        }

        return [
            'isReady' => true,
            'unread' => count($ids),
            'latest' => $latest,
            'fresh' => array_map(function (DatabaseNotification $notification): array {
                ['title' => $title, 'tone' => $tone] = $this->describe($notification);

                return ['title' => $title, 'tone' => $tone];
            }, array_values($fresh)),
        ];
    }

    /**
     * Get one page of messages, newest first
     *
     * @param bool $onlyUnread
     * @param int|null $before
     * @return array{items: list<array<string, mixed>>, hasMore: bool}
     */
    public function page(bool $onlyUnread = false, ?int $before = null): array
    {
        $query = $onlyUnread ? $this->unread() : $this->owned();

        if ($before !== null) {
            $query->where('id', '<', $before);
        }

        $found = array_values($query->orderBy('id', 'DESC')->limit(self::PAGE + 1)->get()->all());

        return [
            'items' => array_map($this->describe(...), array_slice($found, 0, self::PAGE)),
            'hasMore' => count($found) > self::PAGE,
        ];
    }

    /**
     * Mark a message as read or as unread
     *
     * @param int $id
     * @param bool $isRead
     * @return void
     */
    public function mark(int $id, bool $isRead): void
    {
        $this->owned()->where('id', $id)->update(['read_at' => $isRead ? date('Y-m-d H:i:s') : null]);
    }

    /**
     * Mark every message as read
     *
     * @return void
     */
    public function markAll(): void
    {
        $this->unread()->update(['read_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Delete a message
     *
     * @param int $id
     * @return void
     */
    public function delete(int $id): void
    {
        $this->owned()->where('id', $id)->delete();
    }

    /**
     * Delete the messages that are read
     *
     * @return void
     */
    public function deleteRead(): void
    {
        $this->owned()->whereNotNull('read_at')->delete();
    }

    /**
     * Describe a message for the browser
     *
     * @param DatabaseNotification $notification
     * @return array{id: int, title: string, text: string, tone: string, icon: string, url: string|null, link: string, isRead: bool, ago: string, date: string}
     */
    private function describe(DatabaseNotification $notification): array
    {
        $content = $notification->payload();
        $read = static function (string ...$names) use ($content): string {
            foreach ($names as $name) {
                if (is_scalar($content[$name] ?? null) && trim((string) $content[$name]) !== '') {
                    return trim((string) $content[$name]);
                }
            }

            return '';
        };

        $title = $read('title', 'subject');
        $text = $read('message', 'text', 'body');
        $type = Text::headline((string) preg_replace('/Notification$/', '', class_basename((string) $notification->type)));
        $tone = in_array($read('tone'), self::TONES, true) ? $read('tone') : '';
        $date = Carbon::parse((string) $notification->created_at);

        return [
            'id' => (int) $notification->id,
            'title' => $title !== '' ? $title : ($text !== '' ? $text : $type),
            'text' => $title !== '' ? $text : '',
            'tone' => $tone,
            'icon' => Icon::exists($read('icon')) ? $read('icon') : ($tone === '' ? 'bell' : $tone),
            'url' => $this->safeUrl($read('action_url', 'url', 'link')),
            'link' => $read('action_text'),
            'isRead' => $notification->isRead(),
            'ago' => abs(time() - $date->getTimestamp()) < 60 ? 'Just now' : $date->diffForHumans(),
            'date' => $date->format('j M Y, H:i'),
        ];
    }

    /**
     * Get an address that is safe to open, or nothing
     *
     * @param string $url
     * @return string|null
     */
    private function safeUrl(string $url): ?string
    {
        return preg_match('~^(https?://|/(?![/\\\\]))[^\s\x00-\x1f]*$~i', $url) === 1 ? $url : null;
    }

    /**
     * Get a query for the messages of the current user
     *
     * @return Builder
     */
    private function owned(): Builder
    {
        $user = $this->user() ?? throw new \LogicException('Nobody is logged in.');

        return (new DatabaseNotification())->newQuery()
            ->where('notifiable_type', Notifiables::type($user))
            ->where('notifiable_id', $user->getKey());
    }

    /**
     * Get a query for the messages the current user has not read
     *
     * @return Builder
     */
    private function unread(): Builder
    {
        return $this->owned()->whereNull('read_at');
    }

    /**
     * Get the current user, when messages can belong to them
     *
     * @return Model|null
     */
    private function user(): ?Model
    {
        $user = $this->access->user();

        return $user instanceof Model && ctype_digit((string) Notifiables::key($user)) ? $user : null;
    }
}
