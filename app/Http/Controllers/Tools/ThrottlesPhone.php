<?php


namespace App\Http\Controllers\Tools;


use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait ThrottlesPhone
{
    /**
     * Determine if the user has too many failed login attempts.
     *
     * @param Request $request
     * @return bool
     */
    protected function hasTooManyPasswordResetAttempts(Request $request)
    {
        return $this->limiter()->tooManyAttempts(
            $this->throttleKey($request), $this->maxAttempts()
        );
    }

    /**
     * Increment the login attempts for the user.
     *
     * @param Request $request
     * @return void
     */
    protected function incrementPasswordResetAttempts(Request $request)
    {
        $this->limiter()->hit(
            $this->throttleKey($request), $this->decayMinutes() * 60
        );
    }

	/**
     * Count the login attempts for the user.
     *
     * @param Request $request
     * @return int
     */
    protected function countPasswordResetAttempts(Request $request)
    {
        return $this->limiter()->attempts(
            $this->throttleKey($request)
        );
    }

    /**
     * Redirect the user after determining they are locked out.
     *
     * @param Request $request
     *
     * @throws ValidationException
     */
    protected function sendLockoutResponse(Request $request)
    {
        $seconds = $this->limiter()->availableIn(
            $this->throttleKey($request)
        );

        throw ValidationException::withMessages([
            'throttle' => [trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ])],
        ]);
    }

    /**
     * Clear the login locks for the given user credentials.
     *
     * @param Request $request
     * @param $phone
     * @return void
     */
    protected function clearPasswordResetAttempts(Request $request, $phone)
    {
        $this->limiter()->clear($this->phoneThrottleKey($phone));
    }

    /**
     * Fire an event when a lockout occurs.
     *
     * @param Request $request
     * @return void
     */
    protected function fireLockoutEvent(Request $request)
    {
        event(new Lockout($request));
    }

    /**
     * Get the throttle key for the given request.
     *
     * @param Request $request
     * @return string
     */
    protected function throttleKey(Request $request)
    {
        // Le numéro arrive dans l'URL (phone-code/{phone}), pas dans les champs de
        // la requête : input('phone') seul renvoyait null, et le compteur était
        // alors partagé par tous les agents sortant par la même IP.
        return $this->phoneThrottleKey($request->route('phone') ?? $request->input('phone'));
    }

    /**
     * Une seule fabrique de clé, pour que le blocage et le déblocage visent
     * forcément le même compteur.
     *
     * La clé dépend du numéro SEUL, sans l'IP : changer d'IP ne doit pas redonner
     * de nouvelles demandes de code à celui qui cherche à forcer un compte.
     */
    private function phoneThrottleKey($phone): string
    {
        return 'phone-code-requests:' . Str::transliterate(Str::lower((string) $phone));
    }

    /**
     * Get the rate limiter instance.
     *
     * @return RateLimiter
     */
    protected function limiter()
    {
        return app(RateLimiter::class);
    }

    /**
     * Get the maximum number of attempts to allow.
     *
     * @return int
     */
    public function maxAttempts()
    {
        return property_exists($this, 'maxAttempts') ? $this->maxAttempts : 5;
    }

    /**
     * Get the number of minutes to throttle for.
     *
     * @return int
     */
    public function decayMinutes()
    {
        return property_exists($this, 'decayMinutes') ? $this->decayMinutes : 1;
    }
}
