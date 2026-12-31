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
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Pages\ButtonResource;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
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
            'title' => Words::of('New :name', ['name' => Words::inside($source->singular())]),
            'source' => $source,
            'record' => null,
            'form' => $form,
            'fields' => $form->getFieldsFor(true),
            'values' => array_map(static fn(Field $field): string|array => $field->initial(), $form->getFieldsFor(true)),
            'details' => [],
            'schema' => $this->schema($source, null),
            ...$this->relatedGrids($request, [], array_values($form->getFieldsFor(true))),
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
            $record = (new FormWriter($form, resource: $source))->save(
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
     * Show the page of a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return Response
     */
    public function show(Request $request, string $resource, string $key): Response
    {
        $source = $this->resource($resource);

        if ($source instanceof SettingsResource) {
            return redirect($this->desk->url($source->slug()));
        }

        $deleted = $this->desk->deleted($source);

        if ($deleted !== null && $this->find($source, $key) === null && $this->find($deleted, $key) !== null) {
            return redirect($this->desk->recordUrl($deleted, $this->findOrAbort($deleted, $key)));
        }

        $record = $this->findOrAbort($source, $key);
        $related = $this->desk->related($source, $record);
        $overview = (new Presenter($source, $this->desk, $this->access))->present($record, array_keys($related));
        $tab = $this->text($request, 'tab');

        return $this->page('desk::overview', [
            'title' => $source->titleOf($record),
            'source' => $source,
            'record' => $record,
            'overview' => $overview,
            'tab' => isset($overview['tabs'][$tab]) ? $tab : array_key_first($overview['tabs']),
            'editUrl' => $this->canEdit($source, $record) ? $this->desk->editUrl($source, $record) : null,
            'schema' => $this->schema($source, $record),
            ...$this->relatedGrids($request, $related),
        ]);
    }

    /**
     * Show the form of a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @return Response|JsonResponse
     */
    public function edit(Request $request, string $resource, string $key): Response|JsonResponse
    {
        $source = $this->resource($resource);

        if ($source instanceof SettingsResource) {
            return redirect($this->desk->url($source->slug()));
        }

        $record = $this->findOrAbort($source, $key);
        $isModal = $this->text($request, 'modal') !== '';

        if (!$this->canEdit($source, $record)) {
            return $isModal
                ? $this->json(['message' => Words::of('You cannot change this row.')], 403)
                : throw HttpException::fromStatusCode(403, Words::of('You cannot change this row.'));
        }

        $form = $source->getForm();

        if ($isModal) {
            return $this->modal($source, $form, $record);
        }

        $fields = $form->getFieldsFor(false);
        $related = $this->desk->related($source, $record);

        return $this->page('desk::record', [
            'title' => $source->titleOf($record),
            'source' => $source,
            'record' => $record,
            'form' => $form,
            'fields' => $fields,
            'values' => array_map(static fn(Field $field): string|array => $field->value($record), $fields),
            'details' => array_filter($this->details($source, $fields), static fn(Column $column): bool => !isset($related[$column->counts() ?? $column->relation() ?? ''])),
            'schema' => $this->schema($source, $record) + ['versions' => (new FormWriter($form))->versions($record)],
            ...$this->relatedGrids($request, $related, array_values($fields)),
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
            abort(403, Words::of('You cannot change this row.'));
        }

        return $this->answer(function () use ($request, $source, $record): array {
            $body = $this->body($request);
            $form = $source->getForm();
            (new FormWriter($form, resource: $source))->save($record, $body['values'], $body['versions'], $body['force']);
            $fresh = $this->find($source, (string) $record->getKey());

            if ($fresh === null || !$this->access->allows($source, 'view', $fresh)) {
                return ['message' => "{$source->singular()} saved.", 'url' => $this->desk->resourceUrl($source)];
            }

            $fields = $form->getFieldsFor(false);
            $title = $source->titleOf($fresh);

            return [
                'message' => ($source instanceof SettingsResource ? $source->label() : $source->singular()) . ' saved.',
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
            throw HttpException::fromStatusCode(403, Words::of('You cannot do this with this row.'));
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
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }

        try {
            return $file instanceof File
                ? $this->json($field->upload($file))
                : $this->json(['message' => Words::of('The file did not arrive. It may be too large for this server.')], 422);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['message' => $exception->getMessage()], 422);
        }
    }

    /**
     * Send the file of a row to those who may change the row, or who see the file on its page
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
        $name = $this->text($request, 'name');
        $canEdit = $this->access->allows($source, 'update', $record);
        $field = ($canEdit ? $source->getForm()->getFieldsFor(false)[$name] ?? null : null)
            ?? (new Presenter($source, $this->desk, $this->access))->fileField($record, $name);

        if ($field === null && !$canEdit) {
            throw HttpException::fromStatusCode(403, Words::of('You do not have access to this file.'));
        }

        $path = $field instanceof FileField ? $field->pathOf($record) : null;

        if ($path === null) {
            throw HttpException::fromStatusCode(404, Words::of('File not found.'));
        }

        return $this->fileResponse($path);
    }

    /**
     * Determine if the current user may open the form of a row
     *
     * @param Resource $source
     * @param Model $record
     * @return bool
     */
    private function canEdit(Resource $source, Model $record): bool
    {
        return $source->getForm()->getFieldsFor(false) !== [] && $this->access->allows($source, 'update', $record);
    }

    /**
     * Describe the related rows under a page, and every field that the page can show
     *
     * @param Request $request
     * @param array<string, RelatedResource> $related
     * @param list<Field> $fields
     * @return array<string, mixed>
     */
    private function relatedGrids(Request $request, array $related, array $fields = []): array
    {
        $opened = $related[$this->text($request, 'related')] ?? array_values($related)[0] ?? null;

        return [
            'related' => $related,
            'opened' => $opened,
            'counts' => array_map($this->countOf(...), $related),
            'allFields' => array_merge($fields, ...array_values(array_map(static fn(RelatedResource $item): array => array_values($item->getForm()->getFields()), $related))),
            'gridSchema' => $opened === null ? null : $this->gridSchema($opened),
        ];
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

        return $grid->isCounted() ? Words::number((new GridQuery($related, $grid))->rows()->count()) : '';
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
            'title' => $isNew ? Words::of('New :name', ['name' => Words::inside($source->singular())]) : $source->titleOf($record),
            'submit' => $isNew ? Words::of('Create :name', ['name' => Words::inside($source->singular())]) : Words::of('Save changes'),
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
            abort(404, Words::of('Page not found.'));
        }

        if (!$this->access->allows($source, 'create')) {
            abort(403, Words::of('You do not have access to this page.'));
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
        $isAllowed = match (true) {
            $source instanceof ButtonResource => $key === '',
            $key === '' => $this->access->allows($source, 'create'),
            default => $this->access->allows($source, 'update', $this->findOrAbort($source, $key)),
        };

        if (!$isAllowed) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        $field = $source->getForm()->getFieldsFor($key === '')[$this->text($request, 'name')] ?? null;

        return $field?->isLocked() ? null : $field;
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
            'history' => $record !== null && $this->hasHistory($source, $record),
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
