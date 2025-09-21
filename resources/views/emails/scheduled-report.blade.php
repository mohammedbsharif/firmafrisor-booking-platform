<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $reportName }} - Scheduled Report</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background-color: #4472C4;
            color: white;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
        }
        .content {
            background-color: #f9f9f9;
            padding: 20px;
            border-radius: 5px;
        }
        .summary-section {
            margin-bottom: 20px;
            padding: 15px;
            background-color: white;
            border-radius: 5px;
            border-left: 4px solid #4472C4;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 15px 0;
        }
        .kpi-card {
            background: white;
            padding: 15px;
            border-radius: 5px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            text-align: center;
        }
        .kpi-value {
            font-size: 24px;
            font-weight: bold;
            color: #4472C4;
        }
        .kpi-label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        .growth-positive {
            color: #28a745;
        }
        .growth-negative {
            color: #dc3545;
        }
        .attachment-info {
            background-color: #e9ecef;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
        }
        .footer {
            text-align: center;
            color: #666;
            font-size: 12px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }
        .date-range {
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 3px;
            font-weight: bold;
            text-align: center;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $reportName }}</h1>
        <p>{{ $reportType }} | {{ ucfirst($scheduleType) }} Report</p>
    </div>

    <div class="content">
        @if($reportDescription)
            <p>{{ $reportDescription }}</p>
        @endif

        <div class="date-range">
            Report Period: {{ \Carbon\Carbon::parse($dateRange['start'])->format('M j, Y') }} - {{ \Carbon\Carbon::parse($dateRange['end'])->format('M j, Y') }}
        </div>

        @if(isset($summary['kpis']))
            <div class="summary-section">
                <h3>Key Performance Indicators</h3>
                <div class="kpi-grid">
                    @foreach(array_slice($summary['kpis'], 0, 4) as $key => $kpi)
                        <div class="kpi-card">
                            <div class="kpi-value">{{ $kpi['formatted'] ?? $kpi['value'] }}</div>
                            <div class="kpi-label">{{ ucwords(str_replace('_', ' ', $key)) }}</div>
                            @if(isset($kpi['growth']) && $kpi['growth'] != 0)
                                <div class="kpi-growth {{ $kpi['growth'] > 0 ? 'growth-positive' : 'growth-negative' }}">
                                    {{ $kpi['growth'] > 0 ? '+' : '' }}{{ number_format($kpi['growth'], 1) }}%
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(isset($summary['revenue']))
            <div class="summary-section">
                <h3>Revenue Summary</h3>
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['revenue']['total']) }} DKK</div>
                        <div class="kpi-label">Total Revenue</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['revenue']['average_transaction']) }} DKK</div>
                        <div class="kpi-label">Avg Transaction</div>
                    </div>
                    @if($summary['revenue']['growth'] != 0)
                        <div class="kpi-card">
                            <div class="kpi-value {{ $summary['revenue']['growth'] > 0 ? 'growth-positive' : 'growth-negative' }}">
                                {{ $summary['revenue']['growth'] > 0 ? '+' : '' }}{{ number_format($summary['revenue']['growth'], 1) }}%
                            </div>
                            <div class="kpi-label">Growth</div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        @if(isset($summary['bookings']))
            <div class="summary-section">
                <h3>Booking Summary</h3>
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['bookings']['total']) }}</div>
                        <div class="kpi-label">Total Bookings</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['bookings']['completion_rate'], 1) }}%</div>
                        <div class="kpi-label">Completion Rate</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['bookings']['cancellation_rate'], 1) }}%</div>
                        <div class="kpi-label">Cancellation Rate</div>
                    </div>
                </div>
            </div>
        @endif

        @if(isset($summary['customers']))
            <div class="summary-section">
                <h3>Customer Metrics</h3>
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['customers']['total']) }}</div>
                        <div class="kpi-label">Total Customers</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['customers']['new']) }}</div>
                        <div class="kpi-label">New Customers</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-value">{{ number_format($summary['customers']['retention_rate'], 1) }}%</div>
                        <div class="kpi-label">Retention Rate</div>
                    </div>
                </div>
            </div>
        @endif

        <div class="attachment-info">
            <h3>📎 Detailed Report Attached</h3>
            <p>The complete {{ $reportType }} with detailed analytics, charts, and insights is attached to this email.</p>
            <p><strong>File:</strong> {{ basename($filePath) }}</p>
            <p><strong>Generated:</strong> {{ now()->format('M j, Y \a\t g:i A') }}</p>
        </div>
    </div>

    <div class="footer">
        <p>This is an automated report from Firmafrisør Booking Platform</p>
        <p>Generated on {{ now()->format('F j, Y \a\t g:i A') }}</p>
        <p>If you have questions about this report, please contact your system administrator.</p>
    </div>
</body>
</html>