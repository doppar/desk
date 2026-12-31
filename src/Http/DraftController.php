<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Draft;
use Doppar\Desk\Form\DraftStore;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\BinaryFileResponse;

class DraftController extends Controller
{
    /**
     * Keep what somebody filled in so far, unless it is what the form starts with
     *
     * @param Request $request
     * @param string $resource
     * @param DraftStore $store
     * @param string $team
     * @return JsonResponse
     */
    public function store(Request $request, string $resource, DraftStore $store, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $form = $this->creatableForm($source);

        if ($this->draft($source, $form) === null) {
            throw HttpException::fromStatusCode(404, Words::of('Page not found.'));
        }

        $input = $this->input($request);
        $draft = Draft::from($form, is_array($input['values'] ?? null) ? $input['values'] : [], is_scalar($input['step'] ?? null) ? (string) $input['step'] : '');

        $isKept = !$draft->isUntouched($form);

        if ($isKept) {
            $store->save((string) $this->access->userId(), $source->path(), $draft);
        } else {
            $store->delete((string) $this->access->userId(), $source->path());
        }

        return $this->json(['kept' => $isKept]);
    }

    /**
     * Forget what somebody filled in
     *
     * @param string $resource
     * @param DraftStore $store
     * @param string $team
     * @return JsonResponse
     */
    public function destroy(string $resource, DraftStore $store, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $this->creatableForm($source);
        $store->delete((string) $this->access->userId(), $source->path());

        return $this->json(['kept' => false]);
    }

    /**
     * Send a file that waits in the draft of the current user
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return BinaryFileResponse
     */
    public function file(Request $request, string $resource, string $team = ''): BinaryFileResponse
    {
        $source = $this->resource($resource);
        $token = $this->text($request, 'v');
        $path = $this->draft($source, $this->creatableForm($source))?->holds($token) === true ? Uploads::find($token) : null;

        if ($path === null) {
            throw HttpException::fromStatusCode(404, Words::of('File not found.'));
        }

        return $this->fileResponse($path);
    }
}
