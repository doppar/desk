<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Compass\Drivers\MemoryDriver;
use Doppar\Compass\Indexing\SearchIndex;
use Doppar\Compass\Search\SearchRequest;
use Doppar\Compass\Search\SearchResult;

class FakeEngine extends MemoryDriver
{
    public bool $isDown = false;

    public ?int $total = null;

    /**
     * @var list<string>|null
     */
    public ?array $keys = null;

    /**
     * @var list<SearchRequest>
     */
    public array $asked = [];

    public function search(SearchIndex $index, SearchRequest $request): SearchResult
    {
        $this->asked[] = $request;

        if ($this->isDown) {
            throw new \RuntimeException('Nobody is there.');
        }

        $keys = $this->keys ?? parent::search($index, $request)->keys;

        return new SearchResult($keys, $this->total ?? count($keys));
    }
}
