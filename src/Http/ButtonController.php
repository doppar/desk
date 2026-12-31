<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\Answers;
use Doppar\Desk\Pages\Button;
use Doppar\Desk\Pages\ButtonResource;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class ButtonController extends Controller
{
    use ChangesRecords;

    /**
     * Get the form with the values that a button asks for
     *
     * @param string $resource
     * @param string $name
     * @return JsonResponse
     */
    public function show(string $resource, string $name): JsonResponse
    {
        $page = $this->ownPage($resource);
        $button = $this->button($page, $name);
        $form = $this->formOf($page, $button);
        $values = array_map(static fn(Field $field): string|array => $field->initial(), $form->getFieldsFor(true));

        return $this->json([
            'html' => implode('', array_map(static fn(Section $section): string => $section->html($values, true), $form->getSections())),
            'schema' => [
                'record' => '',
                'url' => $this->desk->resourceUrl(new ButtonResource($page, $button)),
                'submit' => $this->desk->url("{$page->slug()}/button/{$button->getName()}"),
                'actions' => (object) [],
                'versions' => (object) [],
            ],
        ]);
    }

    /**
     * Run a button
     *
     * @param Request $request
     * @param string $resource
     * @param string $name
     * @return JsonResponse
     */
    public function run(Request $request, string $resource, string $name): JsonResponse
    {
        $page = $this->ownPage($resource);
        $button = $this->button($page, $name);
        $form = $this->formOf($page, $button);
        $values = $this->input($request)['values'] ?? [];

        try {
            $answers = (new Answers())->describe($form->getFields());

            if (!$form->isEmpty()) {
                (new FormWriter($form))->save($answers, is_array($values) ? $values : []);
            }

            return $this->json(['message' => $button->run($answers->given())]);
        } catch (InvalidForm $exception) {
            return $this->json(['message' => $exception->getMessage(), 'errors' => $exception->errors], 422);
        } catch (\RuntimeException $exception) {
            return $this->json(['message' => $this->refusal($exception)], 422);
        }
    }

    /**
     * Get a button that the current user may use
     *
     * @param Page $page
     * @param string $name
     * @return Button
     */
    private function button(Page $page, string $name): Button
    {
        if (!isset($page->getButtons()[$name])) {
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }

        return $this->desk->buttons($page)[$name] ?? throw HttpException::fromStatusCode(403, Words::of('You cannot do this.'));
    }

    /**
     * Get the form with the values that a button asks for
     *
     * @param Page $page
     * @param Button $button
     * @return Form
     */
    private function formOf(Page $page, Button $button): Form
    {
        return (new ButtonResource($page, $button))->getForm();
    }
}
