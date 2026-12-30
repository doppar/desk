<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\Form\ChangedMeanwhile;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\ChangesRecords;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\BinaryFileResponse;
use Phaseolies\Support\File;

class RecordController extends Controller
{
    use ChangesRecords;

    /**
     * Show the form of a new row
     *
     * @param Request $request
     * @param string $resource
     * @return Response|JsonResponse
     */
    public function create(Request $request, string $resource): Response|JsonResponse
    {
        $source = $this->resource($resource);
        $form = $this->creatableForm($source);

        if ($this->text($request, 'modal') !== '') {
            return $this->modal($source, $form, null);
        }

        return $this->page('desk::record', [
            'title' => 'New ' . lcfirst($source->singular()),
            'source' => $source,
            'record' => null,
            'form' => $form,
            'fields' => $form->getFieldsFor(true),
            'values' => array_map(static fn(Field $field): string|array => $field->initial(), $form->getFieldsFor(true)),
            'details' => [],
            'related' => [],
            'opened' => null,
            'allFields' => array_values($form->getFieldsFor(true)),
            'schema' => $this->schema($source, null),
        ]);
    }

    /**
     * Create a row
     *
     * @param Request $request
     * @param string $resource
     * @return JsonResponse
     */
    public function store(Request $request, string $resource): JsonResponse
    {
        $source = $this->resource($resource);
        $form = $this->creatableForm($source);

        return $this->answer(function () use ($request, $source, $form): array {
            $record = (new FormWriter($form))->save(
                $source->newRecord(),
                $this->body($request)['values'],
                created: $source instanceof RelatedResource ? $source->link(...) : null
            );
            $canOpen = $this->find($source, (string) $record->getKey()) !== null && $this->access->allows($source, 'view', $record);

            return [
                'message' => "{$source->singular()} created.",
                'key' => (string) $record->getKey(),
                'url' => $canOpen ? $this->desk->recordUrl($source, $record) : $this->desk->resourceUrl($source),
            ];
        });
    }

    /**
     * Show the page of a row, with its form for those who may change it
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return Response|JsonResponse
     */
    public function show(Request $request, string $resource, string $key): Response|JsonResponse
    {
        $source = $this->resource($resource);
        $deleted = $this->desk->deleted($source);

        if ($deleted !== null && $this->find($source, $key) === null && $this->find($deleted, $key) !== null) {
            return redirect($this->desk->resourceUrl($deleted, 'record/' . rawurlencode($key)));
        }

        $record = $this->findOrAbort($source, $key);
        $form = $this->access->allows($source, 'update', $record) ? $source->getForm() : new Form();
        $fields = $form->getFieldsFor(false);

        if ($this->text($request, 'modal') !== '') {
            return $fields === [] ? $this->json(['message' => 'You cannot change this row.'], 403) : $this->modal($source, $form, $record);
        }

        $related = $this->desk->related($source, $record);
        $opened = $related[$this->text($request, 'related')] ?? array_values($related)[0] ?? null;

        return $this->page('desk::record', [
            'title' => $source->titleOf($record),
            'source' => $source,
            'record' => $record,
            'form' => $form,
            'fields' => $fields,
            'values' => array_map(static fn(Field $field): string|array => $field->value($record), $fields),
            'details' => array_filter($this->details($source, $fields), static fn(Column $column): bool => !isset($related[$column->counts() ?? $column->relation() ?? ''])),
            'related' => $related,
            'opened' => $opened,
            'counts' => array_map($this->countOf(...), $related),
            'allFields' => array_merge(array_values($fields), ...array_values(array_map(static fn(RelatedResource $item): array => array_values($item->getForm()->getFields()), $related))),
            'gridSchema' => $opened === null ? null : $this->gridSchema($opened),
            'schema' => $this->schema($source, $record) + ['versions' => (new FormWriter($form))->versions($record)],
        ]);
    }

    /**
     * Change a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return JsonResponse
     */
    public function update(Request $request, string $resource, string $key): JsonResponse
    {
        $source = $this->resource($resource);
        $record = $this->findOrAbort($source, $key);

        if (!$this->access->allows($source, 'update', $record)) {
            abort(403, 'You cannot change this row.');
        }

        return $this->answer(function () use ($request, $source, $record): array {
            $body = $this->body($request);
            $form = $source->getForm();
            (new FormWriter($form))->save($record, $body['values'], $body['versions'], $body['force']);
            $fresh = $this->find($source, (string) $record->getKey());

            if ($fresh === null || !$this->access->allows($source, 'view', $fresh)) {
                return ['message' => "{$source->singular()} saved.", 'url' => $this->desk->resourceUrl($source)];
            }

            $fields = $form->getFieldsFor(false);
            $title = $source->titleOf($fresh);

            return [
                'message' => "{$source->singular()} saved.",
                'title' => $title,
                'actions' => $this->questions($source, $fresh),
                'values' => array_map(static fn(Field $field): mixed => $field->state($field->value($fresh)), $fields),
                'versions' => (new FormWriter($form))->versions($fresh),
                'details' => array_map(static fn(Column $column): string => $column->html($fresh), $this->details($source, $fields)),
            ];
        });
    }

    /**
     * Run an action on a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return JsonResponse
     */
    public function run(Request $request, string $resource, string $key): JsonResponse
    {
        $source = $this->resource($resource);
        $record = $this->findOrAbort($source, $key);
        $action = $source->getGrid()->getActions()[$this->body($request)['name']] ?? null;

        if ($action === null || !$action->isOnRows() || !$this->mayRun($this->access, $source, $action, $record)) {
            throw HttpException::fromStatusCode(403, 'You cannot do this with this row.');
        }

        return $this->answer(function () use ($source, $record, $action, $key): array {
            $this->perform($source, $action, $record);
            $place = $source instanceof DeletedResource && $this->find($source->source(), $key) !== null ? $source->source() : $source;

            return [
                'message' => $action->message(1),
                'url' => $this->find($place, $key) === null ? $this->desk->resourceUrl($place) : $this->desk->recordUrl($place, $record),
                'undo' => $this->restorable($this->desk->deleted($source), $this->access, [$record]),
            ];
        });
    }

    /**
     * Get the related rows to pick from
     *
     * @param Request $request
     * @param string $resource
     * @return JsonResponse
     */
    public function choices(Request $request, string $resource): JsonResponse
    {
        $field = $this->field($request, $resource);

        return $this->json([
            'choices' => $field instanceof RelationField ? $field->choices(trim($this->text($request, 'search'))) : [],
        ]);
    }

    /**
     * Keep a file until its form is saved
     *
     * @param Request $request
     * @param string $resource
     * @return JsonResponse
     */
    public function upload(Request $request, string $resource): JsonResponse
    {
        $field = $this->field($request, $resource);
        $file = $request->file('file');

        if (!$field instanceof TakesFiles) {
            throw HttpException::fromStatusCode(404, 'Page not found.');
        }

        try {
            return $file instanceof File
                ? $this->json($field->upload($file))
                : $this->json(['message' => 'The file did not arrive. It may be too large for this server.'], 422);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['message' => $exception->getMessage()], 422);
        }
    }

    /**
     * Send the file of a row to those who may change the row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return BinaryFileResponse
     */
    public function file(Request $request, string $resource, string $key): BinaryFileResponse
    {
        $source = $this->resource($resource);
        $record = $this->findOrAbort($source, $key);

        if (!$this->access->allows($source, 'update', $record)) {
            throw HttpException::fromStatusCode(403, 'You do not have access to this file.');
        }

        $field = $source->getForm()->getFieldsFor(false)[$this->text($request, 'name')] ?? null;
        $path = $field instanceof FileField ? $field->pathOf($record) : null;

        if ($path === null) {
            throw HttpException::fromStatusCode(404, 'File not found.');
        }

        return $this->fileResponse($path);
    }

    /**
     * Get the number of rows of a relation
     *
     * @param RelatedResource $related
     * @return string
     */
    private function countOf(RelatedResource $related): string
    {
        $grid = $related->getGrid();

        return $grid->isCounted() ? number_format((new GridQuery($related, $grid))->rows()->count()) : '';
    }

    /**
     * Send a form to show in a modal
     *
     * @param Resource $source
     * @param Form $form
     * @param Model|null $record
     * @return JsonResponse
     */
    private function modal(Resource $source, Form $form, ?Model $record): JsonResponse
    {
        $isNew = $record === null;
        $values = array_map(static fn(Field $field): string|array => $isNew ? $field->initial() : $field->value($record), $form->getFieldsFor($isNew));
        $sections = $form->getSections();
        usort($sections, static fn(Section $one, Section $other): int => $one->isAside() <=> $other->isAside());

        return $this->json([
            'title' => $isNew ? 'New ' . lcfirst($source->singular()) : $source->titleOf($record),
            'submit' => $isNew ? 'Create ' . lcfirst($source->singular()) : 'Save changes',
            'size' => $form->getModal() ?? 'lg',
            'html' => implode('', array_map(static fn(Section $section): string => $section->html($values, $isNew), $sections)),
            'schema' => $this->schema($source, $record) + ['versions' => $isNew ? (object) [] : (new FormWriter($form))->versions($record)],
        ]);
    }

    /**
     * Do something and tell the browser how it went
     *
     * @param \Closure(): array<string, mixed> $change
     * @return JsonResponse
     */
    private function answer(\Closure $change): JsonResponse
    {
        try {
            return $this->json($change());
        } catch (InvalidForm $exception) {
            return $this->json(['message' => $exception->getMessage(), 'errors' => $exception->errors], 422);
        } catch (ChangedMeanwhile $exception) {
            return $this->json(['message' => $exception->getMessage()], 409);
        } catch (\RuntimeException $exception) {
            return $this->json(['message' => $this->refusal($exception)], 422);
        }
    }

    /**
     * Get the form of a new row, when the current user may create one
     *
     * @param Resource $source
     * @return Form
     */
    private function creatableForm(Resource $source): Form
    {
        $form = $source->getForm();

        if ($form->isEmpty()) {
            abort(404, 'Page not found.');
        }

        if (!$this->access->allows($source, 'create')) {
            abort(403, 'You do not have access to this page.');
        }

        return $form;
    }

    /**
     * Get the field of a form that the current user may fill in
     *
     * @param Request $request
     * @param string $resource
     * @return Field|null
     */
    private function field(Request $request, string $resource): ?Field
    {
        $source = $this->resource($resource);
        $key = $this->text($request, 'key');
        $isAllowed = $key === ''
            ? $this->access->allows($source, 'create')
            : $this->access->allows($source, 'update', $this->findOrAbort($source, $key));

        if (!$isAllowed) {
            abort(403, 'You do not have access to this page.');
        }

        $field = $source->getForm()->getFieldsFor($key === '')[$this->text($request, 'name')] ?? null;

        return $field?->isLocked() ? null : $field;
    }

    /**
     * Find a row with what its page shows
     *
     * @param Resource $source
     * @param string $key
     * @return Model|null
     */
    private function find(Resource $source, string $key): ?Model
    {
        $grid = $source->getGrid();

        return (new GridQuery($source, $grid))->find($key, array_values($grid->getDetails()));
    }

    /**
     * Find a row that the current user may see
     *
     * @param Resource $source
     * @param string $key
     * @return Model
     */
    private function findOrAbort(Resource $source, string $key): Model
    {
        $record = $this->find($source, $key) ?? throw HttpException::fromStatusCode(404, 'Page not found.');

        if (!$this->access->allows($source, 'view', $record)) {
            abort(403, 'You do not have access to this page.');
        }

        return $record;
    }

    /**
     * Get the values of the grid that are not in the form
     *
     * @param Resource $source
     * @param array<string, Field> $fields
     * @return array<string, Column>
     */
    private function details(Resource $source, array $fields): array
    {
        $fields = array_filter($fields, static fn(Field $field): bool => !$field instanceof HiddenField);

        return array_filter(
            $source->getGrid()->getDetails(),
            static fn(Column $column): bool => !isset($fields[$column->relation() ?? $column->getName()]) || $column->counts() !== null
        );
    }

    /**
     * Describe the page for the browser
     *
     * @param Resource $source
     * @param Model|null $record
     * @return array<string, mixed>
     */
    private function schema(Resource $source, ?Model $record): array
    {
        return [
            'record' => $record === null ? '' : (string) $record->getKey(),
            'url' => $this->desk->resourceUrl($source),
            'submit' => $this->desk->recordUrl($source, $record),
            'actions' => $record === null ? (object) [] : $this->questions($source, $record),
        ];
    }

    /**
     * Get the actions of a row with the questions to ask first
     *
     * @param Resource $source
     * @param Model $record
     * @return object
     */
    private function questions(Resource $source, Model $record): object
    {
        return (object) array_map(static fn(Action $action): array => [
            'label' => $action->getLabel(),
            'icon' => $action->getIcon(),
            'danger' => $action->isDanger(),
            'question' => $action->question(1),
        ], $this->actionsFor($this->access, $source, $source->getGrid()->getActions(), $record));
    }

    /**
     * Read what the browser sent
     *
     * @param Request $request
     * @return array{values: array<string, mixed>, versions: array<string, mixed>, force: bool, name: string}
     */
    private function body(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);
        $body = is_array($body) ? $body : [];

        return [
            'values' => is_array($body['values'] ?? null) ? $body['values'] : [],
            'versions' => is_array($body['versions'] ?? null) ? $body['versions'] : [],
            'force' => ($body['force'] ?? false) === true,
            'name' => is_string($body['name'] ?? null) ? $body['name'] : '',
        ];
    }
}
