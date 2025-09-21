<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Response;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class DataExportService
{
    /**
     * Export data in specified format
     */
    public function export(array $data, string $format, array $options = []): string
    {
        return match (strtolower($format)) {
            'csv' => $this->exportCSV($data, $options),
            'excel', 'xlsx' => $this->exportExcel($data, $options),
            'pdf' => $this->exportPDF($data, $options),
            'json' => $this->exportJSON($data, $options),
            'xml' => $this->exportXML($data, $options),
            default => throw new \InvalidArgumentException("Unsupported export format: {$format}"),
        };
    }

    /**
     * Export data as CSV
     */
    public function exportCSV(array $data, array $options = []): string
    {
        $filename = $options['filename'] ?? 'export_' . now()->format('Y-m-d_H-i-s') . '.csv';
        $path = $options['path'] ?? 'exports/csv/';
        $delimiter = $options['delimiter'] ?? ',';
        $enclosure = $options['enclosure'] ?? '"';

        // Flatten data for CSV format
        $flattenedData = $this->flattenDataForCSV($data);

        if (empty($flattenedData)) {
            throw new \Exception('No data to export');
        }

        // Create CSV content
        $csvContent = '';
        $headers = array_keys($flattenedData[0]);

        // Add BOM for UTF-8 Excel compatibility
        $csvContent .= "\xEF\xBB\xBF";

        // Add headers
        $csvContent .= $this->arrayToCSVLine($headers, $delimiter, $enclosure) . "\n";

        // Add data rows
        foreach ($flattenedData as $row) {
            $csvContent .= $this->arrayToCSVLine(array_values($row), $delimiter, $enclosure) . "\n";
        }

        // Store file
        $fullPath = $path . $filename;
        Storage::put($fullPath, $csvContent);

        return $fullPath;
    }

    /**
     * Export data as Excel
     */
    public function exportExcel(array $data, array $options = []): string
    {
        $filename = $options['filename'] ?? 'export_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
        $path = $options['path'] ?? 'exports/excel/';

        return Excel::store(new ExcelExport($data, $options), $path . $filename)
            ? $path . $filename
            : throw new \Exception('Failed to create Excel file');
    }

    /**
     * Export data as PDF
     */
    public function exportPDF(array $data, array $options = []): string
    {
        $filename = $options['filename'] ?? 'export_' . now()->format('Y-m-d_H-i-s') . '.pdf';
        $path = $options['path'] ?? 'exports/pdf/';
        $template = $options['template'] ?? 'reports.default';
        $orientation = $options['orientation'] ?? 'portrait';
        $paperSize = $options['paper_size'] ?? 'a4';

        // Prepare data for template
        $templateData = [
            'data' => $data,
            'title' => $options['title'] ?? 'Report',
            'generated_at' => now(),
            'options' => $options,
        ];

        // Generate PDF
        $pdf = Pdf::loadView("exports.pdf.{$template}", $templateData)
            ->setPaper($paperSize, $orientation);

        // Store file
        $fullPath = $path . $filename;
        Storage::put($fullPath, $pdf->output());

        return $fullPath;
    }

    /**
     * Export data as JSON
     */
    public function exportJSON(array $data, array $options = []): string
    {
        $filename = $options['filename'] ?? 'export_' . now()->format('Y-m-d_H-i-s') . '.json';
        $path = $options['path'] ?? 'exports/json/';
        $prettyPrint = $options['pretty_print'] ?? true;

        $jsonOptions = JSON_UNESCAPED_UNICODE;
        if ($prettyPrint) {
            $jsonOptions |= JSON_PRETTY_PRINT;
        }

        $jsonContent = json_encode($data, $jsonOptions);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('JSON encoding error: ' . json_last_error_msg());
        }

        // Store file
        $fullPath = $path . $filename;
        Storage::put($fullPath, $jsonContent);

        return $fullPath;
    }

    /**
     * Export data as XML
     */
    public function exportXML(array $data, array $options = []): string
    {
        $filename = $options['filename'] ?? 'export_' . now()->format('Y-m-d_H-i-s') . '.xml';
        $path = $options['path'] ?? 'exports/xml/';
        $rootElement = $options['root_element'] ?? 'export';

        $xml = new \SimpleXMLElement("<?xml version='1.0' encoding='UTF-8'?><{$rootElement}></{$rootElement}>");
        $this->arrayToXML($data, $xml);

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $dom->loadXML($xml->asXML());

        // Store file
        $fullPath = $path . $filename;
        Storage::put($fullPath, $dom->saveXML());

        return $fullPath;
    }

    /**
     * Export customer data for GDPR compliance
     */
    public function exportCustomerData(int $customerId, array $options = []): array
    {
        $customer = \App\Models\Tenant\Customer::with([
            'bookings.service',
            'bookings.assignedStaff',
            'actionTokens',
            'reminders'
        ])->findOrFail($customerId);

        // Prepare complete customer data export
        $exportData = [
            'personal_information' => [
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'gender' => $customer->gender,
                'date_of_birth' => $customer->date_of_birth?->toDateString(),
                'preferred_language' => $customer->preferred_language,
                'created_at' => $customer->created_at->toISOString(),
                'updated_at' => $customer->updated_at->toISOString(),
            ],
            'preferences' => [
                'email_notifications' => $customer->email_notifications,
                'sms_notifications' => $customer->sms_notifications,
                'marketing_emails' => $customer->marketing_emails,
                'marketing_sms' => $customer->marketing_sms,
                'service_preferences' => $customer->service_preferences,
                'allergies_conditions' => $customer->allergies_conditions,
            ],
            'gdpr_consent' => [
                'consent_given_at' => $customer->gdpr_consent_at?->toISOString(),
                'consent_ip' => $customer->gdpr_consent_ip,
                'consent_preferences' => $customer->consent_preferences,
            ],
            'booking_history' => $customer->bookings->map(function ($booking) {
                return [
                    'booking_number' => $booking->booking_number,
                    'service_name' => $booking->service->name,
                    'staff_name' => $booking->assignedStaff->name ?? null,
                    'start_time' => $booking->start_time->toISOString(),
                    'end_time' => $booking->end_time->toISOString(),
                    'status' => $booking->status,
                    'total_amount' => $booking->total_amount,
                    'customer_notes' => $booking->customer_notes,
                    'staff_notes' => $booking->staff_notes,
                    'customer_rating' => $booking->customer_rating,
                    'customer_feedback' => $booking->customer_feedback,
                    'created_at' => $booking->created_at->toISOString(),
                ];
            })->toArray(),
            'statistics' => [
                'total_visits' => $customer->total_visits,
                'total_spent' => $customer->total_spent,
                'average_booking_value' => $customer->average_booking_value,
                'loyalty_points' => $customer->loyalty_points,
                'is_vip' => $customer->is_vip,
                'first_visit_date' => $customer->first_visit_date?->toDateString(),
                'last_visit_at' => $customer->last_visit_at?->toISOString(),
                'days_since_last_visit' => $customer->days_since_last_visit,
            ],
            'communication_history' => [
                'action_tokens' => $customer->actionTokens->map(function ($token) {
                    return [
                        'type' => $token->type,
                        'created_at' => $token->created_at->toISOString(),
                        'used_at' => $token->used_at?->toISOString(),
                        'expires_at' => $token->expires_at?->toISOString(),
                    ];
                })->toArray(),
                'reminders' => $customer->reminders->map(function ($reminder) {
                    return [
                        'type' => $reminder->type,
                        'sent_at' => $reminder->sent_at?->toISOString(),
                        'delivered_at' => $reminder->delivered_at?->toISOString(),
                        'status' => $reminder->status,
                    ];
                })->toArray(),
            ],
            'export_metadata' => [
                'exported_at' => now()->toISOString(),
                'export_version' => '1.0',
                'data_retention_period' => $customer->retentionPeriod,
                'gdpr_compliant' => true,
            ],
        ];

        // Export in requested format
        $format = $options['format'] ?? 'json';
        $filePath = $this->export($exportData, $format, array_merge($options, [
            'filename' => "customer_data_{$customerId}_" . now()->format('Y-m-d_H-i-s') . ".{$format}",
            'title' => "Customer Data Export - {$customer->full_name}",
        ]));

        return [
            'file_path' => $filePath,
            'data' => $exportData,
            'customer_id' => $customerId,
            'export_date' => now(),
        ];
    }

    /**
     * Create streaming export for large datasets
     */
    public function streamingExport(Collection $data, string $format, array $options = []): \Generator
    {
        $chunkSize = $options['chunk_size'] ?? 1000;

        foreach ($data->chunk($chunkSize) as $chunk) {
            yield $this->export($chunk->toArray(), $format, $options);
        }
    }

    /**
     * Batch export multiple reports
     */
    public function batchExport(array $reports, array $options = []): array
    {
        $exportedFiles = [];
        $zipFilename = $options['zip_filename'] ?? 'batch_export_' . now()->format('Y-m-d_H-i-s') . '.zip';

        foreach ($reports as $reportName => $reportData) {
            $reportOptions = array_merge($options, [
                'filename' => $reportName . '_' . now()->format('Y-m-d_H-i-s'),
            ]);

            $filePath = $this->export($reportData['data'], $reportData['format'], $reportOptions);
            $exportedFiles[] = $filePath;
        }

        // Create ZIP archive if requested
        if ($options['create_zip'] ?? false) {
            $zipPath = $this->createZipArchive($exportedFiles, $zipFilename);
            return [
                'zip_file' => $zipPath,
                'individual_files' => $exportedFiles,
            ];
        }

        return $exportedFiles;
    }

    /**
     * Helper method to flatten data for CSV export
     */
    public function flattenDataForCSV(array $data, string $prefix = ''): array
    {
        if (empty($data)) {
            return [];
        }

        // If data is not associative array, treat each item as a row
        if (!$this->isAssociativeArray($data)) {
            $result = [];
            foreach ($data as $item) {
                if (is_array($item)) {
                    $result[] = $this->flattenSingleItem($item);
                } else {
                    $result[] = ['value' => $item];
                }
            }
            return $result;
        }

        // Single associative array
        return [$this->flattenSingleItem($data, $prefix)];
    }

    /**
     * Flatten a single item for CSV
     */
    protected function flattenSingleItem(array $item, string $prefix = ''): array
    {
        $flattened = [];

        foreach ($item as $key => $value) {
            $newKey = $prefix ? "{$prefix}.{$key}" : $key;

            if (is_array($value)) {
                if ($this->isAssociativeArray($value)) {
                    $flattened = array_merge($flattened, $this->flattenSingleItem($value, $newKey));
                } else {
                    $flattened[$newKey] = implode(', ', $value);
                }
            } elseif (is_object($value)) {
                if ($value instanceof Carbon) {
                    $flattened[$newKey] = $value->toISOString();
                } else {
                    $flattened[$newKey] = (string) $value;
                }
            } else {
                $flattened[$newKey] = $value;
            }
        }

        return $flattened;
    }

    /**
     * Convert array to CSV line
     */
    protected function arrayToCSVLine(array $data, string $delimiter, string $enclosure): string
    {
        $output = fopen('php://temp', 'r+');
        fputcsv($output, $data, $delimiter, $enclosure);
        rewind($output);
        $line = trim(fgets($output));
        fclose($output);

        return $line;
    }

    /**
     * Convert array to XML
     */
    protected function arrayToXML(array $data, \SimpleXMLElement $xml): void
    {
        foreach ($data as $key => $value) {
            if (is_numeric($key)) {
                $key = 'item';
            }

            if (is_array($value)) {
                $subnode = $xml->addChild($key);
                $this->arrayToXML($value, $subnode);
            } else {
                $xml->addChild($key, htmlspecialchars((string) $value));
            }
        }
    }

    /**
     * Check if array is associative
     */
    protected function isAssociativeArray(array $array): bool
    {
        return array_keys($array) !== range(0, count($array) - 1);
    }

    /**
     * Create ZIP archive from multiple files
     */
    protected function createZipArchive(array $filePaths, string $zipFilename): string
    {
        $zip = new \ZipArchive();
        $zipPath = 'exports/zip/' . $zipFilename;
        $fullZipPath = storage_path('app/' . $zipPath);

        // Ensure directory exists
        $directory = dirname($fullZipPath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if ($zip->open($fullZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
            foreach ($filePaths as $filePath) {
                $fullFilePath = storage_path('app/' . $filePath);
                if (file_exists($fullFilePath)) {
                    $zip->addFile($fullFilePath, basename($filePath));
                }
            }
            $zip->close();
        } else {
            throw new \Exception('Could not create ZIP archive');
        }

        return $zipPath;
    }

    /**
     * Get export file download URL
     */
    public function getDownloadUrl(string $filePath): string
    {
        return route('admin.reports.download', ['file' => base64_encode($filePath)]);
    }

    /**
     * Clean up old export files
     */
    public function cleanupOldExports(int $daysOld = 7): void
    {
        $cutoffDate = now()->subDays($daysOld);

        $directories = ['exports/csv/', 'exports/excel/', 'exports/pdf/', 'exports/json/', 'exports/xml/', 'exports/zip/'];

        foreach ($directories as $directory) {
            $files = Storage::files($directory);

            foreach ($files as $file) {
                if (Storage::lastModified($file) < $cutoffDate->timestamp) {
                    Storage::delete($file);
                }
            }
        }
    }

    /**
     * Get export statistics
     */
    public function getExportStatistics(): array
    {
        $directories = ['exports/csv/', 'exports/excel/', 'exports/pdf/', 'exports/json/', 'exports/xml/', 'exports/zip/'];
        $stats = [];

        foreach ($directories as $directory) {
            $files = Storage::files($directory);
            $totalSize = 0;

            foreach ($files as $file) {
                $totalSize += Storage::size($file);
            }

            $stats[basename($directory, '/')] = [
                'file_count' => count($files),
                'total_size' => $totalSize,
                'total_size_formatted' => $this->formatBytes($totalSize),
            ];
        }

        return $stats;
    }

    /**
     * Format bytes to human readable format
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }
}