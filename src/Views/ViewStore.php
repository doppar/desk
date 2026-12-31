<?php

namespace Doppar\Desk\Views;

use Doppar\Desk\Grid\View;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Query\Builder;
use Phaseolies\Support\Facades\Schema;

class ViewStore
{
    private const TABLE = 'desk_views';

    private const LIMIT = 20;

    private bool $ready = true;

    /**
     * Determine if the table was there the last time it was read
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->ready;
    }

    /**
     * Get the views somebody saved for a resource
     *
     * @param string $userId
     * @param string $resource
     * @return array<string, View>
     */
    public function all(string $userId, string $resource): array
    {
        $views = [];

        foreach ($this->read($userId, $resource) as $row) {
            $row = (array) $row;
            $view = View::saved((int) $row['id'], (string) $row['name'])
                ->filter((string) $row['filter'])
                ->sort((string) $row['sort']);
            $views[$view->getName()] = $view;
        }

        return $views;
    }

    /**
     * Read the rows of one owner, or nothing while the migration has not run
     *
     * @param string $userId
     * @param string $resource
     * @return iterable<mixed>
     */
    private function read(string $userId, string $resource): iterable
    {
        $this->ready = true;

        try {
            return $this->owned($userId, $resource)->orderBy('id')->get();
        } catch (\PDOException $exception) {
            if (Schema::hasTable(self::TABLE)) {
                throw $exception;
            }

            $this->ready = false;

            return [];
        }
    }

    /**
     * Save a view and get its name
     *
     * @param string $userId
     * @param string $resource
     * @param string $name
     * @param string $filter
     * @param string $sort
     * @return string
     */
    public function save(string $userId, string $resource, string $name, string $filter, string $sort): string
    {
        if ($this->owned($userId, $resource)->count() >= self::LIMIT) {
            throw new \InvalidArgumentException(Words::count(self::LIMIT, 'You can keep :count view. Remove one first.', 'You can keep :count views. Remove one first.'));
        }

        $id = $this->query()->insert([
            'user_id' => $userId,
            'resource' => app(Teams::class)->scoped($resource),
            'name' => $name,
            'filter' => $filter,
            'sort' => $sort,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return "my-{$id}";
    }

    /**
     * Remove a view of its owner
     *
     * @param string $userId
     * @param string $resource
     * @param int $id
     * @return void
     */
    public function delete(string $userId, string $resource, int $id): void
    {
        $this->owned($userId, $resource)->where('id', $id)->delete();
    }

    /**
     * Get a query for the views of one owner
     *
     * @param string $userId
     * @param string $resource
     * @return Builder
     */
    private function owned(string $userId, string $resource): Builder
    {
        return $this->query()->where('user_id', $userId)->where('resource', app(Teams::class)->scoped($resource));
    }

    /**
     * Get a query for the table
     *
     * @return Builder
     */
    private function query(): Builder
    {
        return (new Database())->bucket(self::TABLE);
    }
}
