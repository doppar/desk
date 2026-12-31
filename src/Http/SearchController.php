<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Search\Finder;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class SearchController extends Controller
{
    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param Finder $finder
     */
    public function __construct(DeskManager $desk, Access $access, protected readonly Finder $finder)
    {
        parent::__construct($desk, $access);
    }

    /**
     * Get the pages to go to and the rows that were opened before
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function index(Request $request, string $team = ''): JsonResponse
    {
        $this->authorize();

        return $this->json([
            'places' => $this->finder->places(),
            'recent' => $this->finder->recent($this->names($request, 'recent') ?? []),
            'icons' => Icon::all(),
        ]);
    }

    /**
     * Find rows
     *
     * @param Request $request
     * @param string $team
     * @return JsonResponse
     */
    public function rows(Request $request, string $team = ''): JsonResponse
    {
        $this->authorize();

        return $this->json($this->finder->find($this->text($request, 'text'), $this->names($request, 'in')));
    }

    /**
     * Get a list of names from the address
     *
     * @param Request $request
     * @param string $name
     * @return list<string>|null
     */
    private function names(Request $request, string $name): ?array
    {
        $names = json_decode($this->text($request, $name), true);

        return is_array($names) ? array_values(array_filter($names, is_string(...))) : null;
    }
}
