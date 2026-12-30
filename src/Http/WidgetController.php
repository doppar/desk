<?php

namespace Doppar\Desk\Http;

use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class WidgetController extends Controller
{
    /**
     * Get what a widget of the dashboard shows
     *
     * @param Request $request
     * @param string $widget
     * @return JsonResponse
     */
    public function show(Request $request, string $widget): JsonResponse
    {
        $this->authorize();
        $board = $this->desk->board();
        $found = $board->find($widget) ?? $board->find(rawurldecode($widget));

        return $found === null
            ? $this->json(['message' => 'This widget does not exist.'], 404)
            : $this->json($board->data($found, $board->period($this->text($request, 'period'))));
    }
}
