<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Business Report' }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 20px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #4472C4;
        }
        .header h1 {
            color: #4472C4;
            font-size: 24px;
            margin: 0 0 10px 0;
        }
        .header .subtitle {
            color: #666;
            font-size: 14px;
        }
        .meta-info {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 25px;
        }
        .meta-row {
            display: table;
            width: 100%;
            margin-bottom: 5px;
        }
        .meta-label {
            display: table-cell;
            font-weight: bold;
            width: 30%;
        }
        .meta-value {
            display: table-cell;
            width: 70%;
        }
        .section {
            margin-bottom: 30px;
            page-break-inside: avoid;
        }
        .section-title {
            background-color: #4472C4;
            color: white;
            padding: 10px 15px;
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 15px;
        }
        .kpi-grid {
            display: table;
            width: 100%;
            margin-bottom: 20px;
        }
        .kpi-row {
            display: table-row;
        }
        .kpi-card {
            display: table-cell;
            width: 25%;
            padding: 15px;
            margin: 5px;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            text-align: center;
            vertical-align: top;
        }
        .kpi-value {
            font-size: 20px;
            font-weight: bold;
            color: #4472C4;
            margin-bottom: 5px;
        }
        .kpi-label {
            font-size: 11px;
            color: #666;
            text-transform: uppercase;
        }
        .kpi-change {
            font-size: 11px;
            margin-top: 5px;
        }
        .kpi-change.positive {
            color: #28a745;
        }
        .kpi-change.negative {
            color: #dc3545;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .data-table th {
            background-color: #e9ecef;
            padding: 10px;
            text-align: left;
            border: 1px solid #dee2e6;
            font-weight: bold;
        }
        .data-table td {
            padding: 8px 10px;
            border: 1px solid #dee2e6;
            vertical-align: top;
        }
        .data-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        .highlight-box {
            background-color: #e7f3ff;
            border-left: 4px solid #4472C4;
            padding: 15px;
            margin-bottom: 20px;
        }
        .two-column {
            display: table;
            width: 100%;
        }
        .column {
            display: table-cell;
            width: 48%;
            padding-right: 2%;
            vertical-align: top;
        }
        .column:last-child {
            padding-right: 0;
            padding-left: 2%;
        }
        .footer {
            position: fixed;
            bottom: 20px;
            left: 20px;
            right: 20px;
            text-align: center;
            font-size: 10px;
            color: #666;
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
        }
        .page-break {
            page-break-before: always;
        }
        .chart-placeholder {
            width: 100%;
            height: 200px;
            background-color: #f8f9fa;
            border: 2px dashed #dee2e6;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-style: italic;
            margin: 15px 0;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title ?? 'Business Report' }}</h1>
        <div class="subtitle">
            @if(isset($options['period']))
                {{ $options['period'] }}
            @endif
        </div>
    </div>

    <div class="meta-info">
        <div class="meta-row">
            <div class="meta-label">Generated:</div>
            <div class="meta-value">{{ $generated_at->format('F j, Y \a\t g:i A') }}</div>
        </div>
        @if(isset($options['start_date']) && isset($options['end_date']))
        <div class="meta-row">
            <div class="meta-label">Period:</div>
            <div class="meta-value">{{ \Carbon\Carbon::parse($options['start_date'])->format('M j, Y') }} - {{ \Carbon\Carbon::parse($options['end_date'])->format('M j, Y') }}</div>
        </div>
        @endif
        @if(isset($options['filters']) && !empty($options['filters']))
        <div class="meta-row">
            <div class="meta-label">Filters:</div>
            <div class="meta-value">{{ implode(', ', $options['filters']) }}</div>
        </div>
        @endif
    </div>

    {{-- KPIs Section --}}
    @if(isset($data['kpis']))
    <div class="section">
        <div class="section-title">Key Performance Indicators</div>
        <div class="kpi-grid">
            <div class="kpi-row">
                @foreach(array_chunk($data['kpis'], 4, true) as $kpiChunk)
                    @foreach($kpiChunk as $key => $kpi)
                    <div class="kpi-card">
                        <div class="kpi-value">{{ $kpi['formatted'] ?? $kpi['value'] }}</div>
                        <div class="kpi-label">{{ ucwords(str_replace('_', ' ', $key)) }}</div>
                        @if(isset($kpi['growth']) && $kpi['growth'] != 0)
                        <div class="kpi-change {{ $kpi['growth'] > 0 ? 'positive' : 'negative' }}">
                            {{ $kpi['growth'] > 0 ? '+' : '' }}{{ number_format($kpi['growth'], 1) }}%
                        </div>
                        @endif
                    </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>
    @endif

    {{-- Revenue Analytics Section --}}
    @if(isset($data['revenue_analytics']))
    <div class="section">
        <div class="section-title">Revenue Analytics</div>

        <div class="two-column">
            <div class="column">
                <h4>Revenue Summary</h4>
                <table class="data-table">
                    <tr>
                        <td><strong>Total Revenue</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['total_revenue'] ?? 0) }} DKK</td>
                    </tr>
                    <tr>
                        <td><strong>Average Transaction</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['average_transaction'] ?? 0) }} DKK</td>
                    </tr>
                    <tr>
                        <td><strong>Total Transactions</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['total_transactions'] ?? 0) }}</td>
                    </tr>
                </table>
            </div>
            <div class="column">
                <h4>Growth Metrics</h4>
                @if(isset($data['revenue_analytics']['growth_metrics']))
                <table class="data-table">
                    <tr>
                        <td><strong>Current Period</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['growth_metrics']['current_period_revenue'] ?? 0) }} DKK</td>
                    </tr>
                    <tr>
                        <td><strong>Previous Period</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['growth_metrics']['previous_period_revenue'] ?? 0) }} DKK</td>
                    </tr>
                    <tr>
                        <td><strong>Growth Rate</strong></td>
                        <td>{{ number_format($data['revenue_analytics']['growth_metrics']['growth_percentage'] ?? 0, 1) }}%</td>
                    </tr>
                </table>
                @endif
            </div>
        </div>

        @if(isset($data['revenue_analytics']['revenue_by_service']))
        <h4>Revenue by Service</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Service</th>
                    <th>Revenue</th>
                    <th>Bookings</th>
                    <th>Avg Price</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_slice($data['revenue_analytics']['revenue_by_service'], 0, 10) as $service => $metrics)
                <tr>
                    <td>{{ $service }}</td>
                    <td>{{ number_format($metrics['revenue'] ?? 0) }} DKK</td>
                    <td>{{ number_format($metrics['bookings'] ?? 0) }}</td>
                    <td>{{ number_format($metrics['average_price'] ?? 0) }} DKK</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    {{-- Booking Analytics Section --}}
    @if(isset($data['booking_analytics']))
    <div class="section">
        <div class="section-title">Booking Performance</div>

        <div class="two-column">
            <div class="column">
                <h4>Booking Summary</h4>
                <table class="data-table">
                    <tr>
                        <td><strong>Total Bookings</strong></td>
                        <td>{{ number_format($data['booking_analytics']['total_bookings'] ?? 0) }}</td>
                    </tr>
                    @if(isset($data['booking_analytics']['status_breakdown']))
                        @foreach($data['booking_analytics']['status_breakdown'] as $status => $count)
                        <tr>
                            <td>{{ ucwords(str_replace('_', ' ', $status)) }}</td>
                            <td>{{ number_format($count) }}</td>
                        </tr>
                        @endforeach
                    @endif
                </table>
            </div>
            <div class="column">
                <h4>Conversion Rates</h4>
                @if(isset($data['booking_analytics']['conversion_rates']))
                <table class="data-table">
                    @foreach($data['booking_analytics']['conversion_rates'] as $metric => $rate)
                    <tr>
                        <td><strong>{{ ucwords(str_replace('_', ' ', $metric)) }}</strong></td>
                        <td>{{ number_format($rate, 1) }}%</td>
                    </tr>
                    @endforeach
                </table>
                @endif
            </div>
        </div>

        @if(isset($data['booking_analytics']['source_breakdown']))
        <h4>Booking Sources</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Source</th>
                    <th>Bookings</th>
                    <th>Revenue</th>
                    <th>Conversion Rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['booking_analytics']['source_breakdown'] as $source => $metrics)
                <tr>
                    <td>{{ ucwords(str_replace('_', ' ', $source)) }}</td>
                    <td>{{ number_format($metrics['count'] ?? 0) }}</td>
                    <td>{{ number_format($metrics['revenue'] ?? 0) }} DKK</td>
                    <td>{{ number_format($metrics['conversion_rate'] ?? 0, 1) }}%</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    {{-- Customer Analytics Section --}}
    @if(isset($data['customer_analytics']))
    <div class="section">
        <div class="section-title">Customer Analytics</div>

        <div class="two-column">
            <div class="column">
                <h4>Customer Overview</h4>
                <table class="data-table">
                    <tr>
                        <td><strong>Total Customers</strong></td>
                        <td>{{ number_format($data['customer_analytics']['total_customers'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td><strong>New Customers</strong></td>
                        <td>{{ number_format($data['customer_analytics']['new_customers'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td><strong>Active Customers</strong></td>
                        <td>{{ number_format($data['customer_analytics']['active_customers'] ?? 0) }}</td>
                    </tr>
                </table>
            </div>
            <div class="column">
                <h4>Customer Metrics</h4>
                @if(isset($data['customer_analytics']['customer_lifetime_value']))
                <table class="data-table">
                    <tr>
                        <td><strong>Avg Lifetime Value</strong></td>
                        <td>{{ number_format($data['customer_analytics']['customer_lifetime_value']['average'] ?? 0) }} DKK</td>
                    </tr>
                </table>
                @endif
                @if(isset($data['customer_analytics']['customer_retention']['retention_rate']))
                <table class="data-table">
                    <tr>
                        <td><strong>Retention Rate</strong></td>
                        <td>{{ number_format($data['customer_analytics']['customer_retention']['retention_rate'] ?? 0, 1) }}%</td>
                    </tr>
                </table>
                @endif
            </div>
        </div>

        @if(isset($data['customer_analytics']['customer_segmentation']))
        <h4>Customer Segmentation</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Segment</th>
                    <th>Count</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['customer_analytics']['customer_segmentation'] as $segment => $count)
                <tr>
                    <td>{{ ucwords(str_replace('_', ' ', $segment)) }}</td>
                    <td>{{ number_format($count) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    {{-- Service Performance Section --}}
    @if(isset($data['service_performance']))
    <div class="section">
        <div class="section-title">Service Performance</div>

        @if(isset($data['service_performance']['service_popularity']))
        <h4>Most Popular Services</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Service</th>
                    <th>Bookings</th>
                    <th>Category</th>
                    <th>Price</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_slice($data['service_performance']['service_popularity'], 0, 10) as $service)
                <tr>
                    <td>{{ $service['name'] ?? '' }}</td>
                    <td>{{ number_format($service['bookings'] ?? 0) }}</td>
                    <td>{{ $service['category'] ?? '' }}</td>
                    <td>{{ number_format($service['price'] ?? 0) }} DKK</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif

        @if(isset($data['service_performance']['service_revenue']))
        <h4>Service Revenue Performance</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Service</th>
                    <th>Revenue</th>
                    <th>Bookings</th>
                    <th>Avg Value</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_slice($data['service_performance']['service_revenue'], 0, 10) as $service)
                <tr>
                    <td>{{ $service->name ?? '' }}</td>
                    <td>{{ number_format($service->revenue ?? 0) }} DKK</td>
                    <td>{{ number_format($service->bookings ?? 0) }}</td>
                    <td>{{ number_format($service->average_value ?? 0) }} DKK</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    {{-- Staff Performance Section --}}
    @if(isset($data['staff_performance']))
    <div class="section">
        <div class="section-title">Staff Performance</div>

        @if(isset($data['staff_performance']['staff_productivity']))
        <h4>Staff Productivity</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Staff Member</th>
                    <th>Total Bookings</th>
                    <th>Daily Average</th>
                    <th>Productivity Score</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['staff_performance']['staff_productivity'] as $staff)
                <tr>
                    <td>{{ $staff['name'] ?? '' }}</td>
                    <td>{{ number_format($staff['total_bookings'] ?? 0) }}</td>
                    <td>{{ number_format($staff['daily_average'] ?? 0, 1) }}</td>
                    <td>{{ $staff['productivity_score'] ?? 0 }}/5</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif

        @if(isset($data['staff_performance']['staff_revenue']))
        <h4>Staff Revenue Performance</h4>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Staff Member</th>
                    <th>Revenue</th>
                    <th>Bookings</th>
                    <th>Avg Booking Value</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['staff_performance']['staff_revenue'] as $staff)
                <tr>
                    <td>{{ $staff->name ?? '' }}</td>
                    <td>{{ number_format($staff->revenue ?? 0) }} DKK</td>
                    <td>{{ number_format($staff->bookings ?? 0) }}</td>
                    <td>{{ number_format($staff->average_booking_value ?? 0) }} DKK</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    <div class="footer">
        <div>Generated by Firmafrisør Booking Platform | {{ $generated_at->format('F j, Y \a\t g:i A') }}</div>
        <div>Page <span class="pagenum"></span></div>
    </div>
</body>
</html>