<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\MonitoringService;
use Symfony\Component\HttpFoundation\Response;

class MonitoringMiddleware
{
    protected $monitoringService;

    public function __construct(MonitoringService $monitoringService)
    {
        $this->monitoringService = $monitoringService;
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $startTime = microtime(true);
        
        $response = $next($request);
        
        $endTime = microtime(true);
        $processingTime = ($endTime - $startTime) * 1000; // Convert to milliseconds

        // Always log activity, regardless of authentication status
        $this->logActivity($request, $response, $processingTime);

        return $response;
    }

    protected function logActivity(Request $request, Response $response, float $processingTime): void
    {
        try {
            // Get user from the appropriate guard if authenticated, null otherwise
            $user = null;
            if (Auth::guard('api')->check()) {
                $user = Auth::guard('api')->user();
                logger()->debug('MonitoringMiddleware: API user authenticated', ['user_id' => $user->id]);
            } elseif (Auth::guard('web')->check()) {
                $user = Auth::guard('web')->user();
                logger()->debug('MonitoringMiddleware: Web user authenticated', ['user_id' => $user->id]);
            } else {
                logger()->debug('MonitoringMiddleware: No authenticated user', [
                    'path' => $request->path(),
                    'has_bearer' => $request->bearerToken() ? 'yes' : 'no',
                ]);
            }
            
            $routeName = $request->route()?->getName();
            $method = $request->method();
            $path = $request->path();
            
            logger()->info('MonitoringMiddleware: Processing request', [
                'path' => $path,
                'method' => $method,
                'route_name' => $routeName,
                'has_user' => $user ? true : false,
                'status_code' => $response->getStatusCode(),
                'processing_time_ms' => round($processingTime, 2),
            ]);
            
            // Skip logging for certain routes
            if ($this->shouldSkipLogging($routeName, $path)) {
                logger()->debug('MonitoringMiddleware: Skipping logging for route', [
                    'route_name' => $routeName,
                    'path' => $path,
                ]);
                return;
            }

            $activityType = $this->determineActivityType($routeName, $method, $path);
            
            logger()->debug('MonitoringMiddleware: Activity type determined', [
                'activity_type' => $activityType,
                'route_name' => $routeName,
                'method' => $method,
                'path' => $path,
            ]);

            // Capture request input data
            $input = [
                'route' => $routeName,
                'method' => $method,
                'path' => $path,
                'parameters' => $this->sanitizeParameters($request->all()),
                'headers' => $this->sanitizeHeaders($request->headers->all()),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ];

            // Capture response output data
            $responseContent = null;
            if ($response instanceof \Illuminate\Http\JsonResponse) {
                $responseContent = $response->getData(true);
                // Limit response size
                if (is_array($responseContent) || is_object($responseContent)) {
                    $responseContent = $this->limitResponseSize($responseContent);
                }
            }

            $output = [
                'status_code' => $response->getStatusCode(),
                'processing_time_ms' => round($processingTime, 2),
                'success' => $response->getStatusCode() < 400,
                'response_data' => $responseContent,
            ];

            $status = $response->getStatusCode() < 400 ? 'success' : 'failed';

            logger()->info('MonitoringMiddleware: Calling monitoring service', [
                'activity_type' => $activityType,
                'has_user' => $user ? true : false,
                'status' => $status,
            ]);

            // Log with or without user
            $result = $this->monitoringService->log($activityType, $input, $output, $status, $user);
            
            if ($result) {
                logger()->info('MonitoringMiddleware: Activity logged successfully', [
                    'activity_id' => $result->id,
                ]);
            } else {
                logger()->warning('MonitoringMiddleware: Activity logging returned null');
            }

        } catch (\Exception $e) {
            // Log silently to avoid interrupting the application flow
            logger()->error('MonitoringMiddleware: Exception caught', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    protected function shouldSkipLogging(?string $routeName, string $path): bool
    {
        $skipRoutes = [
            'nova.*',
            '*.heartbeat',
            '*.ping',
            'telescope.*',
            'horizon.*',
        ];

        $skipPaths = [
            'assets',
            'css',
            'js',
            'images',
            'fonts',
            '_debugbar',
            'nova-api',
            'telescope',
            'telescope-api',
        ];

        // Skip Telescope routes by route name
        if ($routeName && str_starts_with($routeName, 'telescope.')) {
            return true;
        }

        // Skip Telescope paths
        if (str_contains($path, 'telescope/') || str_starts_with($path, 'telescope')) {
            return true;
        }

        // Skip Nova routes by route name
        if ($routeName && str_starts_with($routeName, 'nova.')) {
            return true;
        }

        // Skip Nova API paths
        if (str_contains($path, 'nova-api/')) {
            return true;
        }

        // Skip admin paths
        if (str_contains($path, 'admin/resources')) {
            return true;
        }
        
        // Skip admin login
        if (str_contains($path, 'admin/login')) {
            return true;
        }

        // Skip Horizon paths
        if (str_contains($path, 'horizon/') || str_starts_with($path, 'horizon')) {
            return true;
        }

        // Skip asset paths and other excluded paths
        foreach ($skipPaths as $skipPath) {
            if (str_contains($path, $skipPath)) {
                return true;
            }
        }

        return false;
    }

    protected function determineActivityType(?string $routeName, string $method, string $path): ?string
    {
        // API Routes
        if (str_starts_with($path, 'api/')) {
            return $this->determineApiActivityType($path, $method);
        }

        // Web Routes
        return $this->determineWebActivityType($routeName, $method, $path);
    }

    protected function determineApiActivityType(string $path, string $method): ?string
    {
        if (str_contains($path, 'login') || str_contains($path, 'auth/login')) {
            return MonitoringService::CONNECTION_DELEGUE;
        }

        if (str_contains($path, 'farmers/sync') || str_contains($path, 'sync/farmers')) {
            return MonitoringService::SYNC_FARMERS;
        }

        if (str_contains($path, 'payments/sync') || str_contains($path, 'sync/payments')) {
            return MonitoringService::SYNC_PAYMENTS;
        }

        if (str_contains($path, 'sealeds/sync') || str_contains($path, 'sync/sealeds')) {
            return MonitoringService::SYNC_SEALEDS;
        }

        // Archive and series endpoints
        if (str_contains($path, 'scelles-series/infos') || str_contains($path, 'sealeds-series/infos')) {
            return MonitoringService::VIEW_SEALEDS_SERIES_INFO;
        }
        
        if (str_contains($path, 'scelles-series') || str_contains($path, 'sealeds-series')) {
            return MonitoringService::VIEW_SEALEDS_SERIES;
        }
        
        if (str_contains($path, 'scelles-archive') || str_contains($path, 'sealeds-archive')) {
            return MonitoringService::VIEW_SEALEDS_ARCHIVE;
        }

        if (str_contains($path, 'farmers-archive')) {
            return MonitoringService::VIEW_FARMERS_ARCHIVE;
        }

        // User and system endpoints
        if (str_contains($path, '/me') || str_ends_with($path, 'me')) {
            return MonitoringService::VIEW_USER_PROFILE;
        }

        if (str_contains($path, 'balance')) {
            return MonitoringService::VIEW_BALANCE;
        }

        if (str_contains($path, 'years')) {
            return MonitoringService::VIEW_YEARS;
        }

        if (str_contains($path, 'certifications')) {
            return MonitoringService::VIEW_CERTIFICATIONS;
        }

        // Device and depot endpoints
        if (str_contains($path, 'device-info') && $method === 'POST') {
            return MonitoringService::DEVICE_INFO_UPDATE;
        }
        
        if (str_contains($path, 'simbox')) {
            return MonitoringService::SIMBOX_OPERATION;
        }

        if (str_contains($path, 'depotvente/limite') || str_contains($path, 'depot/limite')) {
            return MonitoringService::VIEW_DEPOT_LIMITE;
        }

        // Purchase endpoints
        if (str_contains($path, 'purchase-items')) {
            return MonitoringService::VIEW_PURCHASE_ITEMS;
        }
        
        if (str_contains($path, 'purchase/store') && $method === 'POST') {
            return MonitoringService::PURCHASE_ONLINE;
        }
        
        if (str_contains($path, 'purchases') && $method === 'POST') {
            return MonitoringService::PURCHASE_ONLINE;
        }

        if (str_contains($path, 'payments') && $method === 'GET') {
            return MonitoringService::PENDING_PAYMENTS_VIEW;
        }

        if (str_contains($path, 'payments') && $method === 'POST') {
            return MonitoringService::PENDING_PAYMENTS_PAID;
        }

        // System ping/heartbeat
        if (str_contains($path, 'ping') || str_contains($path, 'heartbeat') || str_contains($path, 'health')) {
            return MonitoringService::SYSTEM_PING;
        }

        // Return generic API request type for all other API endpoints
        return MonitoringService::GENERIC_API_REQUEST;
    }

    protected function determineWebActivityType(?string $routeName, string $method, string $path): ?string
    {
        if ($routeName === 'login' && $method === 'POST') {
            return MonitoringService::CONNECTION_BO;
        }

        if (str_contains($path, 'purchases') && $method === 'POST') {
            return MonitoringService::PURCHASE_ONLINE;
        }

        if (str_contains($path, 'payments/pending')) {
            return $method === 'GET' ? MonitoringService::PENDING_PAYMENTS_VIEW : MonitoringService::PENDING_PAYMENTS_PAID;
        }

        if (str_contains($path, 'recharge') && $method === 'POST') {
            if (str_contains($path, 'delegue')) {
                return MonitoringService::RECHARGE_DELEGUE;
            }
            if (str_contains($path, 'cooperative')) {
                return MonitoringService::RECHARGE_COOPERATIVE;
            }
            if (str_contains($path, 'bank')) {
                return MonitoringService::RECHARGE_BANK;
            }
            if (str_contains($path, 'pos')) {
                return MonitoringService::RECHARGE_POS;
            }
        }

        if (str_contains($path, 'withdrawal') && str_contains($path, 'delegue')) {
            return MonitoringService::WITHDRAWAL_DELEGUE;
        }

        if (str_contains($path, 'loading')) {
            if ($method === 'POST') {
                return MonitoringService::CREATE_LOADING;
            }
            if ($method === 'PUT' || $method === 'PATCH') {
                if (str_contains($path, 'finish')) {
                    return MonitoringService::FINISH_LOADING;
                }
                return MonitoringService::LOAD_BAGS;
            }
        }

        if (str_contains($path, 'complaint') && $method === 'POST') {
            return MonitoringService::SEND_COMPLAINT;
        }

        if (str_contains($path, 'depot/sale') && $method === 'POST') {
            return MonitoringService::PAYMENT_DEPOT_SALE;
        }

        // Return generic web request type for all other web endpoints
        return MonitoringService::GENERIC_WEB_REQUEST;
    }

    protected function sanitizeParameters(array $parameters): array
    {
        $sensitiveFields = ['password', 'password_confirmation', 'token', 'api_key', 'secret'];
        
        foreach ($sensitiveFields as $field) {
            if (isset($parameters[$field])) {
                $parameters[$field] = '***HIDDEN***';
            }
        }

        // Limit parameter size
        $sanitized = [];
        foreach ($parameters as $key => $value) {
            if (is_string($value) && strlen($value) > 500) {
                $sanitized[$key] = substr($value, 0, 500) . '...';
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    protected function sanitizeHeaders(array $headers): array
    {
        $sensitiveHeaders = ['authorization', 'cookie', 'x-api-key', 'x-auth-token'];
        $sanitized = [];
        
        foreach ($headers as $key => $values) {
            $lowerKey = strtolower($key);
            if (in_array($lowerKey, $sensitiveHeaders)) {
                $sanitized[$key] = ['***HIDDEN***'];
            } else {
                // Headers are arrays in Laravel, take first value for simplicity
                $sanitized[$key] = is_array($values) ? ($values[0] ?? '') : $values;
            }
        }
        
        return $sanitized;
    }

    protected function limitResponseSize($data, int $maxDepth = 5, int $currentDepth = 0): mixed
    {
        if ($currentDepth >= $maxDepth) {
            return '***TRUNCATED_DEPTH***';
        }

        if (is_array($data)) {
            $limited = [];
            $count = 0;
            foreach ($data as $key => $value) {
                if ($count >= 200) {
                    $limited['***TRUNCATED***'] = 'Array has more than 200 items...';
                    break;
                }
                $limited[$key] = $this->limitResponseSize($value, $maxDepth, $currentDepth + 1);
                $count++;
            }
            return $limited;
        }

        if (is_object($data)) {
            $array = (array) $data;
            return $this->limitResponseSize($array, $maxDepth, $currentDepth);
        }

        if (is_string($data) && strlen($data) > 5000) {
            return substr($data, 0, 5000) . '...***TRUNCATED_STRING***';
        }

        return $data;
    }
}
