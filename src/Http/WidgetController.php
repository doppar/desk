<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class WidgetController extends Controller
{
    /**
     * Get what a widget of the dashboard shows
     *
     * @param Request $request
     * @param string $widget
     * @param string $team
     * @return JsonResponse
     */
    public function show(Request $request, string $widget, string $team = ''): JsonResponse
    {
        $this->authorize();

        return $this->answer($request, $this->desk->board(), $widget);
    }

    /**
     * Read what a widget of a page shows
     *
     * @param Request $request
     * @param string $resource
     * @param string $widget
     * @param string $team
     * @return JsonResponse
     */
    public function ofPage(Request $request, string $resource, string $widget, string $team = ''): JsonResponse
    {
        return $this->answer($request, $this->desk->pageBoard($this->ownPage($resource)), $widget);
    }

    /**
     * Answer with what a widget shows
     *
     * @param Request $request
     * @param Board $board
     * @param string $widget
     * @return JsonResponse
     */
    private function answer(Request $request, Board $board, string $widget): JsonResponse
    {
        $found = $board->find($widget) ?? $board->find(rawurldecode($widget));

        return $found === null
            ? $this->json(['message' => Words::of('This widget does not exist.')], 404)
            : $this->json($board->data($found, $board->period($this->text($request, 'period'))));
    }
}
