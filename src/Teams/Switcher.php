<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Switcher
{
    private const LIMIT = 20;

    /**
     * @param Teams $teams
     * @param Members $members
     * @param Boundary $boundary
     * @param Access $access
     */
    public function __construct(
        private readonly Teams $teams,
        private readonly Members $members,
        private readonly Boundary $boundary,
        private readonly Access $access,
    ) {}

    /**
     * Describe the company that is open, with the pages about it that the current user may see
     *
     * @return array{name: string, face: string, page: string|null, noun: string}|null
     */
    public function current(): ?array
    {
        $team = $this->teams->current();

        if ($team === null) {
            return null;
        }

        $resource = $this->boundary->resource();

        return [
            'name' => $this->nameOf($team),
            'face' => $this->faceOf($team, $resource),
            'page' => $this->access->allows($resource, 'view', $team) ? app(DeskManager::class)->recordUrl($resource, $team) : null,
            'noun' => $resource->singular(),
        ];
    }

    /**
     * Find companies that the current user can open
     *
     * @param string $search
     * @return array{teams: list<array{name: string, url: string, face: string, isOpen: bool}>, hasMore: bool, create: string|null, icons: array<string, string>}
     */
    public function find(string $search = ''): array
    {
        $query = $this->offered();

        if ($query === null) {
            return ['teams' => [], 'hasMore' => false, 'create' => null, 'icons' => []];
        }

        $resource = $this->boundary->resource();
        $title = $resource->titleColumn() ?? $query->getModel()->getRouteKeyName();

        if ($search !== '') {
            $query->whereLike($title, '%' . addcslashes($search, '%_\\') . '%');
        }

        $rows = array_values($query->orderBy($title)->limit(self::LIMIT + 1)->get()->all());
        $open = (string) $this->teams->current()?->getKey();

        return [
            'teams' => array_map(fn(Model $team): array => [
                'name' => $this->nameOf($team),
                'url' => app(DeskManager::class)->teamUrl($team),
                'face' => $this->faceOf($team, $resource),
                'isOpen' => (string) $team->getKey() === $open,
            ], array_slice($rows, 0, self::LIMIT)),
            'hasMore' => count($rows) > self::LIMIT,
            'create' => $this->access->mayCreateTeam() ? app(DeskManager::class)->url('new-team') : null,
            'icons' => array_intersect_key(Icon::all(), ['check' => true, 'plus' => true]),
        ];
    }

    /**
     * Get the company to start in, which is the one that was open last
     *
     * @param string|null $last
     * @return Model|null
     */
    public function home(?string $last): ?Model
    {
        $team = $last === null ? null : $this->teams->findByKey($last);

        if ($team !== null && $this->access->mayOpenTeam($team)) {
            return $team;
        }

        $user = $this->access->user();
        $own = $user instanceof Model ? $this->members->teamsOf($user)->orderBy($this->teams->model()->getKeyName())->first() : null;
        $own ??= $this->offered()?->orderBy($this->teams->model()->getKeyName())->first();

        return $own instanceof Model ? $own : null;
    }

    /**
     * Get the name of a company
     *
     * @param Model $team
     * @return string
     */
    public function nameOf(Model $team): string
    {
        return $this->boundary->resource()->titleOf($team);
    }

    /**
     * Create a company with a name, and make the current user its first member
     *
     * @param string $name
     * @return Model
     */
    public function create(string $name): Model
    {
        $user = $this->access->user();
        $resource = $this->boundary->resource();
        $team = $this->teams->model();
        $title = $resource->titleColumn() ?? throw new \LogicException($resource::class . ' needs a $title, which holds the name of a new ' . $this->teams->relation() . '.');
        $address = $team->getRouteKeyName();
        $team->{$title} = $name;

        if ($address !== $title && $address !== $team->getKeyName()) {
            $team->{$address} = $this->freeAddress($team, $address, $name);
        }

        $form = $resource->getForm();
        $form->beforeSave($team, true);

        if (!$user instanceof Model || !$team->save()) {
            throw new \RuntimeException(Words::of('The row could not be saved.'));
        }

        $this->members->start($team, $user);
        $form->afterSave($team, true);

        return $team;
    }

    /**
     * Get the companies that the current user can open, or nothing when nobody is logged in
     *
     * @return Builder|null
     */
    private function offered(): ?Builder
    {
        $user = $this->access->user();

        return match (true) {
            $this->access->managesTeams() => $this->teams->model()->newQuery(),
            $user instanceof Model => $this->members->teamsOf($user),
            default => null,
        };
    }

    /**
     * Get the picture of a company as HTML, or its initials
     *
     * @param Model $team
     * @param Resource $resource
     * @return string
     */
    private function faceOf(Model $team, Resource $resource): string
    {
        foreach ($resource->getGrid()->getColumns() as $column) {
            $picture = $column->relation() === null ? $column->picture($team) : null;

            if ($picture !== null) {
                return $picture;
            }
        }

        $name = $this->nameOf($team);

        return '<span class="dk-avatar dk-avatar--' . crc32($name) % 6 . '" aria-hidden="true">' . Text::escape(Text::initials($name)) . '</span>';
    }

    /**
     * Get an address that no other company has
     *
     * @param Model $team
     * @param string $column
     * @param string $name
     * @return string
     */
    private function freeAddress(Model $team, string $column, string $name): string
    {
        $base = mb_substr(Text::slug($name), 0, 80) ?: bin2hex(random_bytes(4));
        $address = $base;

        for ($number = 2; $team->newQuery()->withoutSoftDeleteScope()->where($column, $address)->exists(); $number++) {
            $address = $number > 20 ? "{$base}-" . bin2hex(random_bytes(4)) : "{$base}-{$number}";
        }

        return $address;
    }
}
