<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var string[]
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var string[]
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (\Throwable $e) {
            if ($e instanceof \League\OAuth2\Server\Exception\OAuthServerException) {
                logger()->error('OAuth error', [
                    'url' => request()->fullUrl(),
                    'method' => request()->method(),
                    'message' => $e->getMessage(),
                    'hint' => $e->getHint(),
                    'error_type' => $e->getErrorType(),
                    'http_status' => $e->getHttpStatusCode(),
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent()
                ]);

                // Return false to stop this exception from being reported by default exception handler
                return false;
            }
        });
    }
}
