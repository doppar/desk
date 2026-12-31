<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Related\AttachField;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class RelatedController extends Controller
{
    use ChangesRecords;

    /**
     * Send the form to pick rows that exist already
     *
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function show(string $resource, string $team = ''): JsonResponse
    {
        $source = $this->attachable($resource);
        $form = $source->picker();
        $url = $this->desk->resourceUrl($source, 'attach');

        return $this->json([
            'title' => Words::of('Attach :name', ['name' => Words::inside($source->isSingle() ? $source->singular() : $source->label())]),
            'submit' => Words::of('Attach'),
            'again' => false,
            'size' => $form->getModal(),
            'html' => implode('', array_map(static fn(Section $section): string => $section->html(['rows' => []], true), $form->getSections())),
            'schema' => ['record' => '', 'url' => $url, 'submit' => $url, 'actions' => (object) [], 'versions' => (object) []],
        ]);
    }

    /**
     * Get the rows to pick from
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function choices(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $field = $this->attachable($resource)->picker()->getFields()['rows'];

        return $this->json([
            'choices' => $field instanceof AttachField ? $field->choices(trim($this->text($request, 'search'))) : [],
        ]);
    }

    /**
     * Add the picked rows to the relation
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function store(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $source = $this->attachable($resource);
        $body = json_decode((string) $request->getContent(), true);

        try {
            $count = $source->attach(is_array($body) ? ($body['values']['rows'] ?? []) : [], $this->desk->selectionLimit());
        } catch (InvalidForm $exception) {
            return $this->json(['message' => $exception->getMessage(), 'errors' => $exception->errors], 422);
        } catch (\RuntimeException $exception) {
            return $this->json(['message' => $this->refusal($exception)], 422);
        }

        return $this->json(['message' => Words::count($count, ':count :one attached.', ':count :many attached.', ['one' => Words::inside($source->singular()), 'many' => Words::inside($source->label())])]);
    }

    /**
     * Get a relation that the current user may add rows to
     *
     * @param string $resource
     * @return RelatedResource
     */
    private function attachable(string $resource): RelatedResource
    {
        $source = $this->resource($resource);

        if (!$source instanceof RelatedResource) {
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }

        if (!$source->canAttach()) {
            throw HttpException::fromStatusCode(403, Words::of('You do not have access to this page.'));
        }

        return $source;
    }
}
