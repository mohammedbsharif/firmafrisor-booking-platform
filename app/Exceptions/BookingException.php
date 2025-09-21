<?php

namespace App\Exceptions;

use Exception;

class BookingException extends Exception
{
    protected $code = 422;

    public function __construct(string $message = 'Booking error occurred', int $code = 422, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Report the exception.
     */
    public function report(): bool
    {
        // Log booking exceptions for monitoring
        \Log::warning('Booking Exception: ' . $this->getMessage(), [
            'exception' => $this,
            'trace' => $this->getTraceAsString(),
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
                'error' => 'Booking Error',
                'message' => $this->getMessage(),
                'code' => $this->getCode(),
            ], 422);
        }

        return back()->withErrors(['booking' => $this->getMessage()]);
    }
}