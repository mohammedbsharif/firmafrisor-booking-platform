<?php

namespace App\Exceptions;

use Exception;

class BusinessRuleException extends Exception
{
    protected $code = 400;

    public function __construct(string $message = 'Business rule violation', int $code = 400, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Report the exception.
     */
    public function report(): bool
    {
        // Log business rule violations for analysis
        \Log::info('Business Rule Violation: ' . $this->getMessage(), [
            'exception' => get_class($this),
            'message' => $this->getMessage(),
            'user_id' => auth()->id() ?? null,
            'tenant' => tenant('id') ?? null,
        ]);

        return false; // Don't prevent default reporting
    }

    /**
     * Render the exception as an HTTP response.
     */
    public function render($request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Business Rule Violation',
                'message' => $this->getMessage(),
                'code' => $this->getCode(),
            ], 400);
        }

        return back()->withErrors(['business_rule' => $this->getMessage()]);
    }
}