<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\Form\ChangedMeanwhile;
use Doppar\Desk\Form\DraftStore;
use Doppar\Desk\Form\Duplicator;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Form\Review;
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
     * @param string $team
     * @return Response|JsonResponse
     */
    public function create(Request $request, string $resource, string $team = ''): Response|JsonResponse
    {
        $source = $this->resource($resource);
        $form = $this->creatableForm($source);

        return $this->newForm($request, $source, $form);
    }

    /**
     * Create a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function store(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);

        return $this->insert($request, $source, $this->creatableForm($source));
    }

    /**
     * Check one step of a form, or all of them to show everything once more
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function check(Request $request, string $resource, string $team = ''): JsonResponse
    {
        ['values' => $values, 'name' => $name, 'original' => $key] = $this->body($request);

        if ($key === '') {
            $source = $this->resource($resource);
            $form = $this->creatableForm($source);
        } else {
            [$source, $form, $original] = $this->duplicable($resource, $key);
            new Duplicator($source, $original, $form, $this->desk, $this->access);
        }

        $step = ctype_digit($name) ? $form->getSteps()[(int) $name] ?? null : null;

        if ($step === null && $name !== 'review') {
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }

        return $this->answer(static function () use ($source, $form, $step, $values): array {
            $given = (new FormWriter($form, resource: $source))->verify($source->newRecord(), $values, $step?->getNames());

            return ['html' => $step === null ? (new Review($form))->html($given) : ''];
        });
    }

    /**
     * Show the form of a new row that starts from another one
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return Response|JsonResponse
     */
    public function duplicate(Request $request, string $resource, string $key, string $team = ''): Response|JsonResponse
    {
        [$source, $form, $original] = $this->duplicable($resource, $key);

        return $this->newForm($request, $source, $form, $original);
    }

    /**
     * Create a row that started from another one
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return JsonResponse
     */
    public function storeCopy(Request $request, string $resource, string $key, string $team = ''): JsonResponse
    {
        [$source, $form, $original] = $this->duplicable($resource, $key);

        return $this->insert($request, $source, $form, $original);
    }

    /**
     * Show the page of a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return Response
     */
    public function show(Request $request, string $resource, string $key, string $team = ''): Response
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
     * @param string $team
     * @return Response|JsonResponse
     */
    public function edit(Request $request, string $resource, string $key, string $team = ''): Response|JsonResponse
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
            'details' => $this->details($source, $fields, $related),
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
     * @param string $team
     * @return JsonResponse
     */
    public function update(Request $request, string $resource, string $key, string $team = ''): JsonResponse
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
                return ['message' => Words::of(':field saved.', ['field' => $source->singular()]), 'url' => $this->desk->resourceUrl($source)];
            }

            $fields = $form->getFieldsFor(false);
            $title = $source->titleOf($fresh);

            return [
                'message' => Words::of(':field saved.', ['field' => $source instanceof SettingsResource ? $source->label() : $source->singular()]),
                'title' => $title,
                'actions' => $this->questions($source, $fresh),
                'values' => array_map(static fn(Field $field): mixed => $field->state($field->value($fresh)), $fields),
                'versions' => (new FormWriter($form))->versions($fresh),
                'details' => array_map(static fn(Column $column): string => $column->html($fresh), $this->details($source, $fields, $this->desk->related($source, $fresh))),
            ];
        });
    }

    /**
     * Run an action on a row
     *
     * @param Request $request
     * @param string $resource
     * @param string $key
     * @param string $team
     * @return JsonResponse
     */
    public function run(Request $request, string $resource, string $key, string $team = ''): JsonResponse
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
     * @param string $team
     * @return JsonResponse
     */
    public function choices(Request $request, string $resource, string $team = ''): JsonResponse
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
     * @param string $team
     * @return JsonResponse
     */
    public function upload(Request $request, string $resource, string $team = ''): JsonResponse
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
     * @param string $team
     * @return BinaryFileResponse
     */
    public function file(Request $request, string $resource, string $key, string $team = ''): BinaryFileResponse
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
     * Get what is needed to duplicate a row, when the current user may do that
     *
     * @param string $resource
     * @param string $key
     * @return array{0: Resource, 1: Form, 2: Model}
     */
    private function duplicable(string $resource, string $key): array
    {
        $source = $this->resource($resource);
        $form = $this->creatableForm($source);
        $original = $this->findOrAbort($source, $key);

        if (!$this->access->mayDuplicate($source, $original)) {
            throw HttpException::fromStatusCode(403, Words::of('You cannot duplicate this row.'));
        }

        return [$source, $form, $original];
    }

    /**
     * Show the form of a new row, on a page or in a modal
     *
     * @param Request $request
     * @param Resource $source
     * @param Form $form
     * @param Model|null $original
     * @return Response|JsonResponse
     */
    private function newForm(Request $request, Resource $source, Form $form, ?Model $original = null): Response|JsonResponse
    {
        if ($this->text($request, 'modal') !== '') {
            return $this->modal($source, $form, null, $original);
        }

        $fields = $form->getFieldsFor(true);
        $draft = $original === null ? $this->draft($source, $form) : null;
        $values = $this->newValues($source, $form, $original);

        return $this->page('desk::record', [
            'title' => $this->newTitle($source, $original),
            'source' => $source,
            'record' => null,
            'form' => $form,
            'fields' => $fields,
            'values' => $draft?->fill($form, $values) ?? $values,
            'details' => [],
            'schema' => $this->schema($source, null, $original) + ['draft' => $draft?->describe()],
            ...$this->relatedGrids($request, [], array_values($fields)),
        ]);
    }

    /**
     * Save a new row
     *
     * @param Request $request
     * @param Resource $source
     * @param Form $form
     * @param Model|null $original
     * @return JsonResponse
     */
    private function insert(Request $request, Resource $source, Form $form, ?Model $original = null): JsonResponse
    {
        $duplicator = $original === null ? null : new Duplicator($source, $original, $form, $this->desk, $this->access);

        return $this->answer(function () use ($request, $source, $form, $duplicator): array {
            try {
                $record = (new FormWriter($form, resource: $source, action: $duplicator === null ? '' : 'Duplicate'))->save(
                    $source->newRecord(),
                    $this->body($request)['values'],
                    created: static function (Model $record) use ($source, $duplicator): void {
                        if ($source instanceof RelatedResource) {
                            $source->link($record);
                        }

                        $duplicator?->finish($record);
                    }
                );
            } catch (\Throwable $exception) {
                $duplicator?->undo();

                throw $exception;
            }

            if ($duplicator === null && $form->isDrafted() && $this->access->userId() !== null) {
                app(DraftStore::class)->delete($this->access->userId(), $source->path());
            }

            $canOpen = $this->find($source, (string) $record->getKey()) !== null && $this->access->allows($source, 'view', $record);

            return [
                'message' => Words::of(':name created.', ['name' => $source->singular()]),
                'key' => (string) $record->getKey(),
                'url' => $canOpen ? $this->desk->recordUrl($source, $record) : $this->desk->resourceUrl($source),
            ];
        });
    }

    /**
     * Get the title of the form of a new row
     *
     * @param Resource $source
     * @param Model|null $original
     * @return string
     */
    private function newTitle(Resource $source, ?Model $original): string
    {
        return $original === null
            ? Words::of('New :name', ['name' => Words::inside($source->singular())])
            : Words::of('Duplicate :title', ['title' => $source->titleOf($original)]);
    }

    /**
     * Get the values that a new row starts with
     *
     * @param Resource $source
     * @param Form $form
     * @param Model|null $original
     * @return array<string, string|list<string>>
     */
    private function newValues(Resource $source, Form $form, ?Model $original): array
    {
        return $original === null
            ? array_map(static fn(Field $field): string|array => $field->initial(), $form->getFieldsFor(true))
            : (new Duplicator($source, $original, $form, $this->desk, $this->access))->values();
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
     * @param Model|null $original
     * @return JsonResponse
     */
    private function modal(Resource $source, Form $form, ?Model $record, ?Model $original = null): JsonResponse
    {
        $isNew = $record === null;
        $values = $isNew ? $this->newValues($source, $form, $original) : array_map(static fn(Field $field): string|array => $field->value($record), $form->getFieldsFor(false));
        $draft = $isNew && $original === null ? $this->draft($source, $form) : null;

        return $this->json([
            'title' => $isNew ? $this->newTitle($source, $original) : $source->titleOf($record),
            'submit' => $isNew ? Words::of('Create :name', ['name' => Words::inside($source->singular())]) : Words::of('Save changes'),
            'size' => $form->getModal() ?? 'lg',
            'html' => $form->html($draft?->fill($form, $values) ?? $values, $isNew),
            'schema' => $this->schema($source, $record, $original) + ['draft' => $draft?->describe(), 'versions' => $isNew ? (object) [] : (new FormWriter($form))->versions($record)],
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
     * Get the values of the grid that show neither in the form nor as related rows
     *
     * @param Resource $source
     * @param array<string, Field> $fields
     * @param array<string, Resource> $related
     * @return array<string, Column>
     */
    private function details(Resource $source, array $fields, array $related): array
    {
        $fields = array_filter($fields, static fn(Field $field): bool => !$field instanceof HiddenField);

        return array_filter(
            $source->getGrid()->getDetails(),
            static fn(Column $column): bool => (!isset($fields[$column->relation() ?? $column->getName()]) || $column->counts() !== null)
                && !isset($related[$column->counts() ?? $column->relation() ?? ''])
        );
    }

    /**
     * Describe the page for the browser
     *
     * @param Resource $source
     * @param Model|null $record
     * @param Model|null $original
     * @return array<string, mixed>
     */
    private function schema(Resource $source, ?Model $record, ?Model $original = null): array
    {
        return [
            'record' => $record === null ? '' : (string) $record->getKey(),
            'url' => $this->desk->resourceUrl($source),
            'submit' => $original === null ? $this->desk->recordUrl($source, $record) : $this->desk->duplicateUrl($source, $original),
            'copied' => $original === null ? '' : $this->desk->recordUrl($source, $original),
            'original' => $original === null ? '' : (string) $original->getKey(),
            'duplicate' => $record !== null && !$source->getForm()->isEmpty() && $this->access->mayDuplicate($source, $record) ? $this->desk->duplicateUrl($source, $record) : '',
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
     * @return array{values: array<string, mixed>, versions: array<string, mixed>, force: bool, name: string, original: string}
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
            'original' => is_scalar($body['original'] ?? null) ? (string) $body['original'] : '',
        ];
    }
}
