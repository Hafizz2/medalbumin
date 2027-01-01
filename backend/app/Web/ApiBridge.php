<?php

namespace App\Web;

use App\Models\Language;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The web app (medalbumin.com/app) uses the same controllers as the phone app, so both
 * always show the same data and apply the same rules: free/premium, audiences, feature switches.
 * This calls a v1 API controller in-process as the signed-in web user and returns its JSON as an array.
 */
class ApiBridge
{
    /** Calls that hand out answers count against the same "quiz" limits as the phone API. */
    private const GUARDED = [\App\Http\Controllers\Api\V1\QuizController::class => ['start', 'answer']];

    /**
     * @param  class-string  $controller
     * @return array<mixed>
     */
    public static function call(string $controller, string $method, array $input = [], array $args = [], string $verb = 'GET'): array
    {
        $user = auth()->user();
        $request = Request::create('/api/v1/web', $verb, $input);
        $request->setUserResolver(fn () => $user);
        $request->headers->set('Accept', 'application/json');
        if (in_array($method, self::GUARDED[$controller] ?? [], true)) {
            self::throttle($request);
        }

        // Same content language the API middleware would pick.
        $previous = app()->getLocale();
        app()->setLocale(Language::resolve($user?->content_locale));
        $bound = app()->bound('request') ? app('request') : null;
        app()->instance('request', $request);

        try {
            $response = app()->call([app($controller), $method], ['request' => $request] + $args);
        } finally {
            $bound && app()->instance('request', $bound);
            app()->setLocale($previous);
        }

        if ($response instanceof JsonResponse) {
            return $response->getData(true) ?? [];
        }
        if ($response instanceof \Illuminate\Http\Resources\Json\JsonResource) {
            return $response->resolve($request);
        }

        return (array) $response;
    }

    /** Applies the "quiz" rate limits (see AppServiceProvider) to a web-app call: 429 when one is used up. */
    private static function throttle(Request $request): void
    {
        foreach (\Illuminate\Support\Arr::wrap(\Illuminate\Support\Facades\RateLimiter::limiter('quiz')($request)) as $limit) {
            $key = 'web:'.$limit->key;
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
                $limit->responseCallback && ($limit->responseCallback)($request, []);
                throw new HttpException(429, 'You’ve practised a lot today. Take a break and continue later.');
            }
            \Illuminate\Support\Facades\RateLimiter::hit($key, $limit->decaySeconds);
        }
    }

    /** Like call(), but turns API errors into a message for the page instead of an exception. */
    public static function attempt(string $controller, string $method, array $input = [], array $args = [], string $verb = 'GET'): array
    {
        try {
            return ['ok' => true, 'data' => self::call($controller, $method, $input, $args, $verb)];
        } catch (ValidationException $e) {
            return ['ok' => false, 'message' => collect($e->errors())->flatten()->first() ?? $e->getMessage()];
        } catch (HttpException $e) {
            return ['ok' => false, 'message' => $e->getMessage() ?: 'Something went wrong.', 'status' => $e->getStatusCode()];
        }
    }
}
