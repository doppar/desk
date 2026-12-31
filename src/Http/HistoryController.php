<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\History\Change;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\Timeline;
use Doppar\Desk\History\Undo;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class HistoryController extends Controller
{
    use ChangesRecords;

    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param ChangeLog $log
     */
    public function __construct(
        DeskManager $desk,
        Access $access,
        protected readonly ChangeLog $log,
    ) {
        parent::__construct($desk, $access);
    }

    /**
     * Send what happened to a row, the newest first
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return JsonResponse
     */
    public function show(Request $request, string $resource, string $key, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $record = $this->findOrAbort($source, $key);
        $before = (int) $this->text($request, 'before');

        return $this->json(['title' => $source->titleOf($record)] + $this->timeline($source, $record)->page($record, $before > 0 ? $before : null));
    }

    /**
     * Put earlier values of a row back
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return JsonResponse
     */
    public function undo(Request $request, string $resource, string $key, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $record = $this->findOrAbort($source, $key);
        $input = $this->input($request);
        $scope = $input['scope'] ?? null;
        $field = is_string($input['field'] ?? null) ? $input['field'] : '';

        if (!$this->timeline($source, $record)->isUndoable($record)) {
            throw HttpException::fromStatusCode(403, Words::of('You may not undo changes of this row.'));
        }

        $change = is_numeric($input['change'] ?? null) ? $this->log->find($source->origin(), $record, (int) $input['change']) : null;

        if ($change === null || !in_array($scope, [Undo::FIELD, Undo::CHANGE, Undo::ROW], true)) {
            throw HttpException::fromStatusCode(404, Words::of('This change does not exist any more.'));
        }

        return $this->putBack(new Undo($this->log, $source->origin()), $record, $change, $scope, $field, ($input['force'] ?? false) === true);
    }

    /**
     * Put values back and tell how it went
     *
     * @param Undo $undo
     * @param Model $record
     * @param Change $change
     * @param string $scope
     * @param string $field
     * @param bool $isForced
     * @return JsonResponse
     */
    private function putBack(Undo $undo, Model $record, Change $change, string $scope, string $field, bool $isForced): JsonResponse
    {
        $values = $undo->values($record, $change, $scope, $field);
        $again = $isForced || $scope === Undo::ROW ? [] : $undo->changedAgain($record, $change, $values);

        if ($values === []) {
            return $this->json(['message' => Words::of('There is nothing to put back.')], 422);
        }

        if ($again !== []) {
            return $this->json(['message' => Words::of(':fields changed again after this. Undo it anyway?', ['fields' => $this->listed($again)])], 409);
        }

        try {
            ['done' => $done, 'left' => $left] = $undo->run($record, $values);
        } catch (InvalidForm $exception) {
            return $this->json(['message' => $undo->explain($exception)], 422);
        } catch (\RuntimeException $exception) {
            return $this->json(['message' => $this->refusal($exception)], 422);
        }

        return $this->json([
            'message' => trim(($done === [] ? '' : Words::of(':fields put back.', ['fields' => $this->listed($done)]) . ' ')
                . ($left === [] ? '' : Words::of(':fields could not be put back completely.', ['fields' => $this->listed($left)]))),
        ]);
    }

    /**
     * Get the history of a row, when the current user may see it
     *
     * @param Resource $source
     * @param Model $record
     * @return Timeline
     */
    private function timeline(Resource $source, Model $record): Timeline
    {
        $timeline = new Timeline($source, $this->desk, $this->access, $this->log);

        return $timeline->isOpen($record) ? $timeline : throw HttpException::fromStatusCode(403, Words::of('You may not see the history of this row.'));
    }

    /**
     * Write a few names as a part of a sentence
     *
     * @param list<string> $names
     * @return string
     */
    private function listed(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : Words::of(':names and :last', ['names' => Words::list($names), 'last' => (string) $last]);
    }
}
