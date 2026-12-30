<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;

abstract class Controller
{
    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        protected readonly DeskManager $desk,
        protected readonly Access $access,
    ) {}

    /**
     * Stop when the current user may not open the panel
     *
     * @return void
     */
    protected function authorize(): void
    {
        if (!$this->access->canOpen()) {
            abort(403, 'You do not have access to this page.');
        }
    }

    /**
     * Get a resource that the current user may open
     *
     * @param string $slug
     * @return Resource
     */
    protected function resource(string $slug): Resource
    {
        $this->authorize();
        $resource = $this->desk->findOrAbort($slug);

        if (!$this->access->allows($resource, 'view')) {
            abort(403, 'You do not have access to this page.');
        }

        return $resource;
    }
}
