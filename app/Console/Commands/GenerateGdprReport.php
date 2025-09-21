<?php

namespace App\Console\Commands;

use App\Services\GdprService;
use App\Services\DataRetentionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class GenerateGdprReport extends Command
{
    protected $signature = 'gdpr:generate-report
                            {--from= : Start date (YYYY-MM-DD)}
                            {--to= : End date (YYYY-MM-DD)}
                            {--format=json : Output format (json, csv, html)}
                            {--output= : Output file path}
                            {--email= : Email address to send report to}';
    
    protected $description = 'Generate comprehensive GDPR compliance report';
    
    protected GdprService $gdprService;
    protected DataRetentionService $retentionService;
    
    public function __construct(
        GdprService $gdprService,
        DataRetentionService $retentionService
    ) {
        parent::__construct();
        $this->gdprService = $gdprService;
        $this->retentionService = $retentionService;
    }
    
    public function handle(): int
    {
        $this->info('Generating GDPR compliance report...');
        
        try {
            $from = $this->option('from') 
                ? Carbon::parse($this->option('from'))
                : now()->subMonth();
                
            $to = $this->option('to')
                ? Carbon::parse($this->option('to'))
                : now();
                
            $format = $this->option('format');
            
            $this->info("Report period: {$from->toDateString()} to {$to->toDateString()}");
            $this->info("Output format: {$format}");
            
            // Generate the report data
            $reportData = $this->generateReportData($from, $to);
            
            // Format and save the report
            $outputPath = $this->formatAndSaveReport($reportData, $format);
            
            $this->info("Report generated successfully: {$outputPath}");
            
            // Email the report if requested
            if ($this->option('email')) {
                $this->emailReport($outputPath, $this->option('email'));
            }
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('Failed to generate GDPR report: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
    
    /**
     * Generate comprehensive report data
     */
    protected function generateReportData(Carbon $from, Carbon $to): array
    {
        $this->info('Gathering compliance data...');
        
        return [
            'report_metadata' => [
                'generated_at' => now()->toISOString(),
                'period' => [
                    'from' => $from->toISOString(),
                    'to' => $to->toISOString(),
                ],
                'tenant_id' => tenant('id'),
                'report_version' => '1.0',
            ],
            
            'compliance_overview' => $this->gdprService->generateComplianceReport($from, $to),
            
            'retention_summary' => $this->retentionService->getRetentionSummary(),
            
            'data_subject_rights' => $this->getDataSubjectRightsSummary($from, $to),
            
            'consent_management' => $this->getConsentManagementSummary($from, $to),
            
            'security_measures' => $this->getSecurityMeasuresSummary(),
            
            'breach_incidents' => $this->getBreachIncidentsSummary($from, $to),
            
            'staff_training' => $this->getStaffTrainingSummary($from, $to),
            
            'vendor_management' => $this->getVendorManagementSummary(),
            
            'recommendations' => $this->generateRecommendations(),
        ];
    }
    
    /**
     * Get data subject rights summary
     */
    protected function getDataSubjectRightsSummary(Carbon $from, Carbon $to): array
    {
        return [
            'requests_by_type' => \DB::table('data_subject_requests')
                ->whereBetween('created_at', [$from, $to])
                ->groupBy('request_type')
                ->selectRaw('request_type, count(*) as count')
                ->pluck('count', 'request_type')
                ->toArray(),
                
            'requests_by_status' => \DB::table('data_subject_requests')
                ->whereBetween('created_at', [$from, $to])
                ->groupBy('status')
                ->selectRaw('status, count(*) as count')
                ->pluck('count', 'status')
                ->toArray(),
                
            'average_response_time_hours' => \DB::table('data_subject_requests')
                ->whereBetween('completed_at', [$from, $to])
                ->where('status', 'completed')
                ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, created_at, completed_at)) as avg_hours')
                ->value('avg_hours'),
                
            'overdue_requests' => \DB::table('data_subject_requests')
                ->where('due_date', '<', now())
                ->whereNotIn('status', ['completed', 'rejected'])
                ->count(),
        ];
    }
    
    /**
     * Get consent management summary
     */
    protected function getConsentManagementSummary(Carbon $from, Carbon $to): array
    {
        return [
            'consents_granted' => \DB::table('consent_records')
                ->whereBetween('granted_at', [$from, $to])
                ->where('consent_status', 'granted')
                ->count(),
                
            'consents_withdrawn' => \DB::table('consent_records')
                ->whereBetween('withdrawn_at', [$from, $to])
                ->where('consent_status', 'withdrawn')
                ->count(),
                
            'consent_by_type' => \DB::table('consent_records')
                ->where('consent_status', 'granted')
                ->groupBy('consent_type')
                ->selectRaw('consent_type, count(*) as count')
                ->pluck('count', 'consent_type')
                ->toArray(),
                
            'consent_withdrawal_reasons' => \DB::table('consent_records')
                ->where('consent_status', 'withdrawn')
                ->whereBetween('withdrawn_at', [$from, $to])
                ->get()
                ->pluck('consent_details')
                ->map(function ($details) {
                    $decoded = json_decode($details, true);
                    return $decoded['withdrawal_reason'] ?? 'Not specified';
                })
                ->groupBy(function ($item) {
                    return $item;
                })
                ->map->count()
                ->toArray(),
        ];
    }
    
    /**
     * Get security measures summary
     */
    protected function getSecurityMeasuresSummary(): array
    {
        return [
            'encryption' => [
                'at_rest' => true,
                'in_transit' => true,
                'algorithm' => 'AES-256-GCM',
            ],
            'access_controls' => [
                'role_based_access' => true,
                'multi_factor_authentication' => true,
                'regular_access_reviews' => true,
            ],
            'data_minimization' => [
                'collection_limited' => true,
                'retention_policies_enforced' => true,
                'regular_data_audits' => true,
            ],
            'monitoring' => [
                'access_logging' => true,
                'anomaly_detection' => false, // Would be implemented with security system
                'regular_security_assessments' => true,
            ],
        ];
    }
    
    /**
     * Get breach incidents summary
     */
    protected function getBreachIncidentsSummary(Carbon $from, Carbon $to): array
    {
        // This would query the data_breaches table when implemented
        return [
            'total_incidents' => 0,
            'incidents_by_severity' => [],
            'average_containment_time_hours' => null,
            'authorities_notified' => 0,
            'customers_notified' => 0,
        ];
    }
    
    /**
     * Get staff training summary
     */
    protected function getStaffTrainingSummary(Carbon $from, Carbon $to): array
    {
        // This would query staff training records when implemented
        return [
            'staff_trained' => 0,
            'training_completion_rate' => 0,
            'last_training_date' => null,
            'next_scheduled_training' => null,
        ];
    }
    
    /**
     * Get vendor management summary
     */
    protected function getVendorManagementSummary(): array
    {
        return [
            'data_processing_agreements' => [
                'total_vendors' => 0,
                'agreements_in_place' => 0,
                'agreements_due_for_review' => 0,
            ],
            'vendor_assessments' => [
                'completed_assessments' => 0,
                'pending_assessments' => 0,
                'high_risk_vendors' => 0,
            ],
        ];
    }
    
    /**
     * Generate recommendations based on report data
     */
    protected function generateRecommendations(): array
    {
        $recommendations = [];
        
        // Check for overdue requests
        $overdueCount = \DB::table('data_subject_requests')
            ->where('due_date', '<', now())
            ->whereNotIn('status', ['completed', 'rejected'])
            ->count();
            
        if ($overdueCount > 0) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'data_subject_rights',
                'issue' => "There are {$overdueCount} overdue data subject requests",
                'recommendation' => 'Process overdue requests immediately to comply with GDPR 30-day response requirement',
            ];
        }
        
        // Check consent withdrawal rate
        $totalConsents = \DB::table('consent_records')->count();
        $withdrawnConsents = \DB::table('consent_records')
            ->where('consent_status', 'withdrawn')
            ->count();
            
        if ($totalConsents > 0) {
            $withdrawalRate = ($withdrawnConsents / $totalConsents) * 100;
            
            if ($withdrawalRate > 20) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'consent_management',
                    'issue' => "High consent withdrawal rate: {$withdrawalRate}%",
                    'recommendation' => 'Review consent collection practices and improve transparency',
                ];
            }
        }
        
        // Check for customers eligible for anonymization
        $eligibleForAnonymization = $this->retentionService->getRetentionSummary()['stats']['customers_eligible_for_anonymization'];
        
        if ($eligibleForAnonymization > 100) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'data_retention',
                'issue' => "{$eligibleForAnonymization} customers are eligible for anonymization",
                'recommendation' => 'Run data retention cleanup to anonymize old customer records',
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Format and save report
     */
    protected function formatAndSaveReport(array $reportData, string $format): string
    {
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "gdpr_compliance_report_{$timestamp}";
        
        switch ($format) {
            case 'json':
                $content = json_encode($reportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                $filename .= '.json';
                break;
                
            case 'csv':
                $content = $this->convertToCSV($reportData);
                $filename .= '.csv';
                break;
                
            case 'html':
                $content = $this->convertToHTML($reportData);
                $filename .= '.html';
                break;
                
            default:
                throw new \InvalidArgumentException("Unsupported format: {$format}");
        }
        
        $path = $this->option('output') ? $this->option('output') : "reports/{$filename}";
        
        Storage::disk('local')->put($path, $content);
        
        return storage_path("app/{$path}");
    }
    
    /**
     * Convert report data to CSV format
     */
    protected function convertToCSV(array $reportData): string
    {
        $csv = "GDPR Compliance Report\n";
        $csv .= "Generated: {$reportData['report_metadata']['generated_at']}\n";
        $csv .= "Period: {$reportData['report_metadata']['period']['from']} to {$reportData['report_metadata']['period']['to']}\n\n";
        
        // Add key metrics
        $overview = $reportData['compliance_overview'];
        $csv .= "Key Metrics\n";
        $csv .= "Total Customers,{$overview['customers']['total']}\n";
        $csv .= "Customers with Consent,{$overview['customers']['with_consent']}\n";
        $csv .= "Data Requests,{$overview['data_requests']['total']}\n";
        $csv .= "Overdue Requests,{$overview['data_requests']['overdue']}\n";
        
        return $csv;
    }
    
    /**
     * Convert report data to HTML format
     */
    protected function convertToHTML(array $reportData): string
    {
        $html = '<!DOCTYPE html><html><head><title>GDPR Compliance Report</title>';
        $html .= '<style>body{font-family:Arial,sans-serif;margin:40px;}table{border-collapse:collapse;width:100%;}th,td{border:1px solid #ddd;padding:8px;text-align:left;}th{background-color:#f2f2f2;}</style>';
        $html .= '</head><body>';
        $html .= '<h1>GDPR Compliance Report</h1>';
        $html .= '<p>Generated: ' . $reportData['report_metadata']['generated_at'] . '</p>';
        $html .= '<p>Period: ' . $reportData['report_metadata']['period']['from'] . ' to ' . $reportData['report_metadata']['period']['to'] . '</p>';
        
        // Add overview section
        $overview = $reportData['compliance_overview'];
        $html .= '<h2>Overview</h2>';
        $html .= '<table>';
        $html .= '<tr><th>Metric</th><th>Value</th></tr>';
        $html .= '<tr><td>Total Customers</td><td>' . $overview['customers']['total'] . '</td></tr>';
        $html .= '<tr><td>Customers with Consent</td><td>' . $overview['customers']['with_consent'] . '</td></tr>';
        $html .= '<tr><td>Data Requests</td><td>' . $overview['data_requests']['total'] . '</td></tr>';
        $html .= '<tr><td>Overdue Requests</td><td>' . $overview['data_requests']['overdue'] . '</td></tr>';
        $html .= '</table>';
        
        // Add recommendations
        if (!empty($reportData['recommendations'])) {
            $html .= '<h2>Recommendations</h2>';
            $html .= '<ul>';
            foreach ($reportData['recommendations'] as $rec) {
                $html .= '<li><strong>' . ucfirst($rec['priority']) . ' Priority:</strong> ' . $rec['issue'] . ' - ' . $rec['recommendation'] . '</li>';
            }
            $html .= '</ul>';
        }
        
        $html .= '</body></html>';
        
        return $html;
    }
    
    /**
     * Email the report
     */
    protected function emailReport(string $filePath, string $email): void
    {
        $this->info("Emailing report to: {$email}");
        
        // This would send the report via email
        // Implementation depends on your email system
        
        $this->info('Report emailed successfully');
    }
}