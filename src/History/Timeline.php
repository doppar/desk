<?php

namespace Doppar\Desk\History;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

final class Timeline
{
    public const PER_PAGE = 20;

    private const SHORT = 60;

    private readonly Resource $resource;

    private ?Tracker $tracker = null;

    /**
     * @var \WeakMap<Model, array{canUpdate: bool, canUndo: bool, related: list<string>, now: array<string, string|list<string>>}>
     */
    private \WeakMap $known;

    /**
     * @param Resource $resource
     * @param DeskManager $desk
     * @param Access $access
     * @param ChangeLog $log
     */
    public function __construct(
        Resource $resource,
        private readonly DeskManager $desk,
        private readonly Access $access,
        private readonly ChangeLog $log,
    ) {
        $this->resource = $resource->origin();
        $this->known = new \WeakMap();
    }

    /**
     * Determine if the current user may see what happened to the rows, or to one of them
     *
     * @param Model|null $record
     * @return bool
     */
    public function isOpen(?Model $record = null): bool
    {
        return $this->resource->getHistory()->isEnabled()
            && $this->log->isReady()
            && $this->access->allows($this->resource, 'view', $record)
            && $this->access->allows($this->resource, 'history', $record);
    }

    /**
     * Determine if the current user may put earlier values of a row back
     *
     * @param Model $record
     * @return bool
     */
    public function isUndoable(Model $record): bool
    {
        return $this->resource->getHistory()->isUndoable()
            && !$record->trashed()
            && $this->isOpen($record)
            && $this->access->allows($this->resource, 'update', $record)
            && $this->access->allows($this->resource, 'undo', $record);
    }

    /**
     * Determine if everybody who may see the rows may see all of them, so that the name of a row that is gone is no secret
     *
     * @return bool
     */
    public function isSameForAll(): bool
    {
        $all = $this->resource->newEntity()->newQuery();
        $shown = $this->resource->query();

        return !$this->access->needsRecord($this->resource, 'view')
            && !$this->access->needsRecord($this->resource, 'history')
            && $shown->toSql() === $all->toSql();
    }

    /**
     * Get one part of the history of a row
     *
     * @param Model $record
     * @param int|null $before
     * @return array{html: string, next: int|null}
     */
    public function page(Model $record, ?int $before = null): array
    {
        $changes = $this->log->of($this->resource, $record, self::PER_PAGE + 1, $before);
        $hasMore = count($changes) > self::PER_PAGE;
        $changes = array_slice($changes, 0, self::PER_PAGE);
        $this->prepare($changes);
        $html = '';

        foreach ($changes as $index => $change) {
            $html .= $this->entry($record, $change, $before === null && $index === 0);
        }

        return ['html' => $html, 'next' => $hasMore ? (int) $changes[self::PER_PAGE - 1]->id : null];
    }

    /**
     * Read the names of all related rows in some changes at once
     *
     * @param list<Change> $changes
     * @return void
     */
    public function prepare(array $changes): void
    {
        $this->tracker()->prepare(array_map(static fn(Change $change): array => $change->changes(), $changes));
    }

    /**
     * Get the names of the fields of a change that the current user may see
     *
     * @param Model $record
     * @param Change $change
     * @return array<string, string>
     */
    public function labels(Model $record, Change $change): array
    {
        $labels = [];
        $known = $this->about($record);

        foreach ($change->changes() as $name => $values) {
            $label = $this->tracker()->label($name, $known['canUpdate']);

            if ($label === null && is_string($values['label'] ?? null) && in_array($name, $known['related'], true)) {
                $label = Words::of($values['label']);
            }

            if ($label !== null) {
                $labels[$name] = $label;
            }
        }

        return $labels;
    }

    /**
     * Get the HTML of what changed, the old value beside the new one
     *
     * @param Model $record
     * @param Change $change
     * @param bool $withButtons
     * @return string
     */
    public function lines(Model $record, Change $change, bool $withButtons = false): string
    {
        $html = '';

        foreach ($this->labels($record, $change) as $name => $label) {
            $undo = $withButtons && $this->canPutBack($record, $change, $name)
                ? '<button type="button" class="dk-round" data-undo="' . Undo::FIELD . '" data-field="' . Text::escape($name) . '" aria-label="' . Text::escape(Words::of('Undo :field', ['field' => $label])) . '" title="' . Text::escape(Words::of('Undo')) . '">' . Icon::svg('undo') . '</button>'
                : '';
            $html .= '<div><dt>' . Text::escape($label) . '</dt><dd>' . $this->difference($name, $change->changes()[$name]) . "</dd>{$undo}</div>";
        }

        return $html === '' ? '' : "<dl class=\"dk-changes\">{$html}</dl>";
    }

    /**
     * Get the HTML of one change
     *
     * @param Model $record
     * @param Change $change
     * @param bool $isLast
     * @return string
     */
    private function entry(Model $record, Change $change, bool $isLast): string
    {
        $name = $change->user_name === '' ? Words::of('Somebody') : (string) $change->user_name;
        $known = $this->about($record);
        $fields = array_filter(array_keys($this->labels($record, $change)), fn(string $field): bool => $this->canPutBack($record, $change, $field));
        $buttons = count($fields) > 1 ? $this->button(Undo::CHANGE, 'undo', Words::of('Undo this change')) : '';
        $buttons .= $known['canUndo'] && !$isLast && in_array($change->event, [Change::CREATED, Change::UPDATED], true)
            ? $this->button(Undo::ROW, 'clock', $change->event === Change::CREATED ? Words::of('Go back to the first version') : Words::of('Go back to before this'))
            : '';

        return "<li data-change=\"{$change->id}\">"
            . '<span class="dk-avatar dk-avatar--' . crc32($name) % 6 . '" aria-hidden="true">' . Text::escape(Text::initials($name)) . '</span>'
            . '<div class="dk-history__item"><p><b>' . Text::escape($name) . '</b> ' . Text::escape($this->sentence($change)) . ' '
            . DateColumn::make('created_at')->relative()->html($change) . '</p>'
            . $this->lines($record, $change, true)
            . ($buttons === '' ? '' : "<div class=\"dk-history__undo\">{$buttons}</div>") . '</div></li>';
    }

    /**
     * Say what somebody did
     *
     * @param Change $change
     * @return string
     */
    private function sentence(Change $change): string
    {
        $row = ['name' => Words::inside($this->resource->singular())];

        return match (true) {
            $change->event === Change::CREATED && $change->action === 'Import' => Words::of('created this :name with an import', $row),
            $change->event === Change::CREATED => Words::of('created this :name', $row),
            $change->event === Change::DELETED => Words::of('deleted this :name', $row),
            $change->event === Change::RESTORED => Words::of('restored this :name', $row),
            $change->event === Change::ERASED => Words::of('deleted this :name forever', $row),
            $change->action === 'Undo' => Words::of('put earlier values back'),
            $change->action === 'Import' => Words::of('changed this :name with an import', $row),
            $change->action === 'Move' => Words::of('moved this :name', $row),
            $change->action !== '' => Words::of('ran ":action"', ['action' => Words::of((string) $change->action)]),
            default => Words::of('changed this :name', $row),
        };
    }

    /**
     * Get the HTML of the difference between two values
     *
     * @param string $name
     * @param array<string, mixed> $values
     * @return string
     */
    private function difference(string $name, array $values): string
    {
        if (isset($values['label'])) {
            return $this->tags((array) ($values['removed'] ?? []), (array) ($values['added'] ?? []), (int) ($values['more'] ?? 0));
        }

        if (!isset($values['from'], $values['to'])) {
            return $this->note(Words::of('Changed. The value is never shown.'));
        }

        ['from' => $from, 'to' => $to] = $values;

        if (is_array($from) && is_array($to)) {
            $removed = $this->tracker()->items($name, array_values(array_diff($from, $to)));
            $added = $this->tracker()->items($name, array_values(array_diff($to, $from)));

            if ($removed !== null && $added !== null) {
                return $removed === [] && $added === [] ? $this->note(Words::of('The order changed.')) : $this->tags($removed, $added);
            }
        }

        $before = $this->tracker()->text($name, $from);
        $after = $this->tracker()->text($name, $to);

        if ($before !== '' && $after !== '' && (max(mb_strlen($before), mb_strlen($after)) > self::SHORT || str_contains($before . $after, "\n"))) {
            return $before === $after
                ? $this->note(Words::of('Only the formatting changed.'))
                : '<div class="dk-diff">' . TextDiff::html($before, $after) . '</div>';
        }

        return '<span class="dk-changes__old">' . ($this->tracker()->badge($name, $from) ?? $this->short($before)) . '</span>'
            . Icon::svg('arrow-right') . '<span class="dk-hidden">' . Text::escape(Words::of('became')) . '</span>'
            . '<span class="dk-changes__new">' . ($this->tracker()->badge($name, $to) ?? $this->short($after)) . '</span>';
    }

    /**
     * Get the HTML of a remark in place of a value
     *
     * @param string $text
     * @return string
     */
    private function note(string $text): string
    {
        return '<i class="dk-changes__note">' . Text::escape($text) . '</i>';
    }

    /**
     * Get the HTML of a value on its own
     *
     * @param string $text
     * @return string
     */
    private function short(string $text): string
    {
        return match (true) {
            $text === '' => $this->note(Words::of('Empty')),
            mb_strlen($text) > self::SHORT * 5 => Text::escape(mb_substr($text, 0, self::SHORT * 5)) . '…',
            default => Text::escape($text),
        };
    }

    /**
     * Get the HTML of what was taken out of a list and added to it
     *
     * @param array<int, mixed> $removed
     * @param array<int, mixed> $added
     * @param int $more
     * @return string
     */
    private function tags(array $removed, array $added, int $more = 0): string
    {
        $tag = static fn(string $kind, string $sign, string $word): \Closure => static fn(mixed $text): string => "<span class=\"dk-tag dk-tag--{$kind}\"><span class=\"dk-hidden\">" . Text::escape($word) . " </span><i aria-hidden=\"true\">{$sign}</i>" . Text::escape(Text::plain($text)) . '</span>';

        return '<span class="dk-tags">' . implode('', array_map($tag('removed', '−', Words::of('Removed')), $removed)) . implode('', array_map($tag('added', '+', Words::of('Added')), $added))
            . ($more > 0 ? '<span class="dk-tag dk-tag--more">' . Text::escape(Words::of('+:count more', ['count' => Words::number($more)])) . '</span>' : '') . '</span>';
    }

    /**
     * Get the HTML of a button that puts values back
     *
     * @param string $scope
     * @param string $icon
     * @param string $text
     * @return string
     */
    private function button(string $scope, string $icon, string $text): string
    {
        return "<button type=\"button\" class=\"dk-text-button\" data-undo=\"{$scope}\">" . Icon::svg($icon) . "<span>{$text}</span></button>";
    }

    /**
     * Determine if the earlier value of a field can come back and is not there already
     *
     * @param Model $record
     * @param Change $change
     * @param string $name
     * @return bool
     */
    private function canPutBack(Model $record, Change $change, string $name): bool
    {
        $known = $this->about($record);
        $values = ChangeLog::earlier($change);

        return $known['canUndo'] && isset($values[$name]) && $this->tracker()->canPutBack($name) && ($known['now'][$name] ?? null) !== $values[$name];
    }

    /**
     * Get what the current user may do with a row, and the values it has now
     *
     * @param Model $record
     * @return array{canUpdate: bool, canUndo: bool, related: list<string>, now: array<string, string|list<string>>}
     */
    private function about(Model $record): array
    {
        return $this->known[$record] ??= [
            'canUpdate' => $this->access->allows($this->resource, 'update', $record),
            'canUndo' => $canUndo = $this->isUndoable($record),
            'related' => array_keys($this->desk->related($this->resource, $record)),
            'now' => $canUndo ? $this->tracker()->read($record) : [],
        ];
    }

    /**
     * Get what is followed of the rows
     *
     * @return Tracker
     */
    private function tracker(): Tracker
    {
        return $this->tracker ??= new Tracker($this->resource);
    }
}
