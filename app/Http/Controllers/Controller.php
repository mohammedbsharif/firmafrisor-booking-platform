<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Get the current tenant from the request
     */
    protected function getCurrentTenant()
    {
        return app()->bound('tenant') ? app('tenant') : null;
    }

    /**
     * Return a JSON response
     */
    protected function jsonResponse($data = [], int $status = 200, array $headers = [])
    {
        return response()->json($data, $status, $headers);
    }

    /**
     * Return a success JSON response
     */
    protected function successResponse($data = [], string $message = 'Success', int $status = 200)
    {
        return $this->jsonResponse([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Return an error JSON response
     */
    protected function errorResponse(string $message = 'Error', int $status = 400, $data = [])
    {
        return $this->jsonResponse([
            'success' => false,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Validate tenant context
     */
    protected function validateTenantContext()
    {
        $tenant = $this->getCurrentTenant();

        if (!$tenant) {
            abort(404, 'Tenant not found');
        }

        if (!$tenant->is_active) {
            abort(503, 'Service temporarily unavailable');
        }

        if (!$tenant->hasActiveSubscription()) {
            abort(402, 'Payment required');
        }

        return $tenant;
    }

    /**
     * Check if user has permission for current tenant
     */
    protected function checkTenantPermission(string $permission)
    {
        $tenant = $this->getCurrentTenant();
        $user = auth()->user();

        if (!$user || !$tenant) {
            abort(403, 'Unauthorized');
        }

        if (!$user->canInTenant($permission, $tenant)) {
            abort(403, 'Insufficient permissions');
        }

        return true;
    }
}