<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\Cookie;
use Phaseolies\Http\Response\JsonResponse;

class LanguageController extends Controller
{
    /**
     * Remember the language that somebody picked, on this device and with their account
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function update(Request $request): JsonResponse
    {
        $languages = app(Languages::class);
        $language = $this->input($request)['language'] ?? null;

        if (!is_string($language) || !isset($languages->offered()[$language])) {
            return $this->json(['message' => Words::of('Pick one of the languages.')], 422);
        }

        $languages->remember($language);
        $response = $this->json(['language' => $language]);
        $response->headers->setCookie(Cookie::create(Languages::COOKIE, $language, time() + 31536000, secure: $request->isSecure()));

        return $response;
    }
}
