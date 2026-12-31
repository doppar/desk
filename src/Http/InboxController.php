<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Notifications\Inbox;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class InboxController extends Controller
{
    private const ICONS = ['bell', 'check', 'trash', 'draft'];

    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param Inbox $inbox
     */
    public function __construct(DeskManager $desk, Access $access, protected readonly Inbox $inbox)
    {
        parent::__construct($desk, $access);
    }

    /**
     * Get one page of messages
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function index(Request $request, string $team = ''): JsonResponse
    {
        $this->open();
        $state = $this->inbox->state();
        $before = $this->text($request, 'before');
        $page = $state['isReady']
            ? $this->inbox->page($this->text($request, 'only') === 'unread', ctype_digit($before) ? (int) $before : null)
            : ['items' => [], 'hasMore' => false];
        $names = array_unique([...self::ICONS, ...array_column($page['items'], 'icon')]);

        return $this->json([...$state, ...$page, 'icons' => array_combine($names, array_map(Icon::svg(...), $names))]);
    }

    /**
     * Get what is new
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function state(Request $request, string $team = ''): JsonResponse
    {
        $this->open();
        $since = $this->text($request, 'since');

        return $this->json($this->inbox->state(ctype_digit($since) ? (int) $since : null));
    }

    /**
     * Mark every message as read
     *
     * @param string $team
     * @return JsonResponse
     */
    public function markAll(string $team = ''): JsonResponse
    {
        $this->open();
        $this->inbox->markAll();

        return $this->json($this->inbox->state());
    }

    /**
     * Delete the messages that are read
     *
     * @param string $team
     * @return JsonResponse
     */
    public function clear(string $team = ''): JsonResponse
    {
        $this->open();
        $this->inbox->deleteRead();

        return $this->json($this->inbox->state());
    }

    /**
     * Mark a message as read or as unread
     *
     * @param Request $request
     * @param string $id
     * @param string $team
     * @return JsonResponse
     */
    public function mark(Request $request, string $id, string $team = ''): JsonResponse
    {
        $this->open();
        $this->inbox->mark((int) $id, (bool) ($this->input($request)['read'] ?? true));

        return $this->json($this->inbox->state());
    }

    /**
     * Delete a message
     *
     * @param string $id
     * @param string $team
     * @return JsonResponse
     */
    public function destroy(string $id, string $team = ''): JsonResponse
    {
        $this->open();
        $this->inbox->delete((int) $id);

        return $this->json($this->inbox->state());
    }

    /**
     * Stop when the current user has no bell
     *
     * @return void
     */
    private function open(): void
    {
        $this->authorize();

        if (!$this->inbox->isOn()) {
            abort(404, Words::of('This page does not exist.'));
        }
    }
}
