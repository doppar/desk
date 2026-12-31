<?php

namespace Doppar\Desk\Query;

use Closure;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Related
{
    /**
     * Keep the rows that have a related row, or the rows that have none
     *
     * The related rows are read once instead of once per row, which is what keeps large tables fast.
     *
     * @param Builder $query
     * @param string $relation
     * @param Closure(Builder): mixed|null $match
     * @param bool $present
     * @return void
     */
    public static function apply(Builder $query, string $relation, ?Closure $match = null, bool $present = true): void
    {
        if (str_contains($relation, '.')) {
            [$relation, $rest] = explode('.', $relation, 2);
            $inner = $match;
            $match = static fn(Builder $related) => self::apply($related, $rest, $inner);
        }

        $model = $query->getModel();

        if (!self::isPlain($model, $relation)) {
            $inside = self::inside($model, $match);
            $present ? $query->present($relation, $inside) : $query->absent($relation, $inside);

            return;
        }

        $column = $model->getLastRelationType() === 'bindToMany' ? $model->getKeyName() : $model->getLastLocalKey();
        $keys = self::keys($model, $match);

        $present
            ? $query->whereIn($column, $keys)
            : $query->whereNested(static fn(Builder $nested) => $nested->whereNotIn($column, $keys)->orWhereNull($column));
    }

    /**
     * Get an empty entity of the relation that a model defined last
     *
     * @param Model $model
     * @return Model
     */
    public static function entity(Model $model): Model
    {
        $class = $model->getLastRelatedModel();

        return is_subclass_of($class, Model::class) ? new $class() : throw new \LogicException("\"{$class}\" is not an entity.");
    }

    /**
     * Add the limit of the company that is open to a match
     *
     * @param Model $model
     * @param Closure(Builder): mixed|null $match
     * @return Closure(Builder): mixed|null
     */
    private static function inside(Model $model, ?Closure $match): ?Closure
    {
        $limit = app(Boundary::class)->forRelated($model);

        return $limit === null || $match === null ? $match ?? $limit : static function (Builder $related) use ($limit, $match): void {
            $match($related);
            $limit($related);
        };
    }

    /**
     * Get the keys that the related rows point at
     *
     * @param Model $model
     * @param Closure(Builder): mixed|null $match
     * @return Builder|\Phaseolies\Database\Entity\Query\Builder
     */
    private static function keys(Model $model, ?Closure $match): Builder|\Phaseolies\Database\Entity\Query\Builder
    {
        $related = self::entity($model);
        $foreignKey = $model->getLastForeignKey();
        $rows = app(Boundary::class)->limitRelated($related->newQuery(), $model);

        if ($match !== null) {
            $rows->whereNested($match);
        }

        if ($model->getLastRelationType() !== 'bindToMany') {
            return $rows->select($foreignKey)->whereNotNull($foreignKey);
        }

        $links = (new Database($model->getConnectionName()))
            ->bucket((string) $model->getLastPivotTable())
            ->select($foreignKey)
            ->whereNotNull($foreignKey);

        return $match === null && $related->getSoftDeleteColumn() === null && $rows->toSql() === $related->newQuery()->toSql()
            ? $links
            : $links->whereIn((string) $model->getLastRelatedKey(), $rows->select($related->getKeyName()));
    }

    /**
     * Determine if a relation is only a link between two tables, without conditions of its own
     *
     * @param Model $model
     * @param string $relation
     * @return bool
     */
    private static function isPlain(Model $model, string $relation): bool
    {
        if (!method_exists($model, $relation)) {
            return false;
        }

        $defined = $model->{$relation}();
        $related = $model->getLastRelatedModel();

        if (!$defined instanceof Builder || self::entity($model)->getConnectionName() !== $model->getConnectionName()) {
            return false;
        }

        $type = $model->getLastRelationType();
        $keys = [$model->getLastForeignKey(), $type === 'bindToMany' ? $model->getLastRelatedKey() : $model->getLastLocalKey()];

        $bare = match ($type) {
            'bindToMany' => $model->bindToMany($related, $keys[0], $keys[1], $model->getLastPivotTable()),
            'bindTo' => $model->bindTo($related, ...$keys),
            'linkOne' => $model->linkOne($related, ...$keys),
            'linkMany' => $model->linkMany($related, ...$keys),
            default => null,
        };

        return $bare !== null && $bare->toSql() === $defined->toSql();
    }
}
