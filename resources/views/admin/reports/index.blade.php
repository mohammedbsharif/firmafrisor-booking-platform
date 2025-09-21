@extends('layouts.admin')

@section('title', 'Reports & Analytics')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0">Reports & Analytics</h1>
                <div class="d-flex gap-2">
                    <div class="input-group" style="width: 300px;">
                        <input type="date" id="startDate" class="form-control" value="{{ $startDate }}">
                        <span class="input-group-text">to</span>
                        <input type="date" id="endDate" class="form-control" value="{{ $endDate }}">
                    </div>
                    <button type="button" class="btn btn-primary" onclick="refreshDashboard()">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row mb-4" id="kpiCards">
        @if(isset($dashboardData['kpis']))
            @foreach($dashboardData['kpis'] as $key => $kpi)
                <div class="col-md-3 mb-3">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6 class="card-title text-muted mb-1">{{ ucwords(str_replace('_', ' ', $key)) }}</h6>
                                    <h3 class="mb-0">{{ $kpi['formatted'] ?? $kpi['value'] }}</h3>
                                    @if(isset($kpi['growth']) && $kpi['growth'] != 0)
                                        <small class="text-{{ $kpi['growth'] > 0 ? 'success' : 'danger' }}">
                                            <i class="fas fa-{{ $kpi['growth'] > 0 ? 'arrow-up' : 'arrow-down' }}"></i>
                                            {{ abs($kpi['growth']) }}%
                                        </small>
                                    @endif
                                </div>
                                <div class="text-primary">
                                    <i class="fas fa-chart-line fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif
    </div>

    <!-- Charts Row -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Revenue Trends</h5>
                </div>
                <div class="card-body">
                    <canvas id="revenueChart" height="100"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Booking Sources</h5>
                </div>
                <div class="card-body">
                    <canvas id="sourceChart" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions and Reports -->
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Available Reports</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        @foreach($availableReports as $report)
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="me-3">
                                                <i class="fas fa-{{ $report['icon'] }} fa-2x text-primary"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h6 class="card-title mb-1">{{ $report['name'] }}</h6>
                                                <p class="card-text small text-muted">{{ $report['description'] }}</p>
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                        Generate
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <li><a class="dropdown-item" href="#" onclick="generateReport('{{ $report['route'] }}', 'view')">View Report</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="generateReport('{{ $report['route'] }}', 'pdf')">Export PDF</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="generateReport('{{ $report['route'] }}', 'excel')">Export Excel</a></li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Quick Stats</h5>
                </div>
                <div class="card-body" id="quickStats">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>Today's Bookings</span>
                        <span class="badge bg-primary" id="todayBookings">Loading...</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>Today's Revenue</span>
                        <span class="badge bg-success" id="todayRevenue">Loading...</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>Capacity Utilization</span>
                        <span class="badge bg-info" id="capacityUtilization">Loading...</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span>Staff on Duty</span>
                        <span class="badge bg-secondary" id="staffOnDuty">Loading...</span>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="card-title mb-0">Recent Activity</h5>
                </div>
                <div class="card-body" id="recentActivity">
                    <div class="text-center text-muted">
                        <i class="fas fa-spinner fa-spin"></i> Loading...
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
let revenueChart, sourceChart;

// Initialize charts on page load
document.addEventListener('DOMContentLoaded', function() {
    initializeCharts();
    loadRealTimeData();

    // Refresh real-time data every 30 seconds
    setInterval(loadRealTimeData, 30000);
});

function initializeCharts() {
    // Revenue Chart
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    revenueChart = new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: [],
            datasets: [{
                label: 'Revenue (DKK)',
                data: [],
                borderColor: '#4472C4',
                backgroundColor: 'rgba(68, 114, 196, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString() + ' DKK';
                        }
                    }
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });

    // Source Chart
    const sourceCtx = document.getElementById('sourceChart').getContext('2d');
    sourceChart = new Chart(sourceCtx, {
        type: 'doughnut',
        data: {
            labels: [],
            datasets: [{
                data: [],
                backgroundColor: [
                    '#4472C4',
                    '#E70000',
                    '#70AD47',
                    '#FFC000',
                    '#5B9BD5'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });

    loadChartData();
}

function loadChartData() {
    const startDate = document.getElementById('startDate').value;
    const endDate = document.getElementById('endDate').value;

    // Load revenue chart data
    fetch(`{{ route('admin.reports.api.chart-data') }}?chart_type=line&data_source=revenue_trends&start_date=${startDate}&end_date=${endDate}`)
        .then(response => response.json())
        .then(data => {
            revenueChart.data.labels = data.data.labels;
            revenueChart.data.datasets[0].data = data.data.datasets[0].data;
            revenueChart.update();
        })
        .catch(error => console.error('Error loading revenue chart:', error));

    // Load source chart data
    fetch(`{{ route('admin.reports.api.booking-analytics') }}?start_date=${startDate}&end_date=${endDate}`)
        .then(response => response.json())
        .then(data => {
            if (data.source_breakdown) {
                const sources = Object.keys(data.source_breakdown);
                const counts = Object.values(data.source_breakdown).map(item => item.count || item);

                sourceChart.data.labels = sources.map(s => s.replace('_', ' ').toUpperCase());
                sourceChart.data.datasets[0].data = counts;
                sourceChart.update();
            }
        })
        .catch(error => console.error('Error loading source chart:', error));
}

function loadRealTimeData() {
    fetch('{{ route('admin.reports.real-time') }}')
        .then(response => response.json())
        .then(data => {
            // Update quick stats
            document.getElementById('todayBookings').textContent = data.today_metrics.bookings || 0;
            document.getElementById('todayRevenue').textContent = (data.today_metrics.revenue || 0).toLocaleString() + ' DKK';
            document.getElementById('capacityUtilization').textContent = Math.round(data.quick_stats.capacity_utilization || 0) + '%';
            document.getElementById('staffOnDuty').textContent = data.quick_stats.staff_on_duty || 0;

            // Update recent activity
            const activityHtml = data.recent_activity.map(activity => `
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <small class="text-muted">${activity.time}</small><br>
                        <span>${activity.action} - ${activity.customer}</span>
                    </div>
                </div>
            `).join('');

            document.getElementById('recentActivity').innerHTML = activityHtml || '<div class="text-muted">No recent activity</div>';
        })
        .catch(error => console.error('Error loading real-time data:', error));
}

function refreshDashboard() {
    const startDate = document.getElementById('startDate').value;
    const endDate = document.getElementById('endDate').value;

    // Show loading state
    document.querySelector('h1').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Reports & Analytics';

    // Reload dashboard data
    fetch(`{{ route('admin.reports.dashboard-data') }}?start_date=${startDate}&end_date=${endDate}`)
        .then(response => response.json())
        .then(data => {
            // Update KPI cards
            updateKPICards(data.kpis);

            // Reload charts
            loadChartData();

            // Remove loading state
            document.querySelector('h1').textContent = 'Reports & Analytics';
        })
        .catch(error => {
            console.error('Error refreshing dashboard:', error);
            document.querySelector('h1').textContent = 'Reports & Analytics';
        });
}

function updateKPICards(kpis) {
    const kpiContainer = document.getElementById('kpiCards');

    if (!kpis) return;

    let html = '';
    Object.entries(kpis).forEach(([key, kpi]) => {
        const growthClass = kpi.growth > 0 ? 'success' : (kpi.growth < 0 ? 'danger' : 'muted');
        const growthIcon = kpi.growth > 0 ? 'arrow-up' : (kpi.growth < 0 ? 'arrow-down' : 'minus');

        html += `
            <div class="col-md-3 mb-3">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h6 class="card-title text-muted mb-1">${key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}</h6>
                                <h3 class="mb-0">${kpi.formatted || kpi.value}</h3>
                                ${kpi.growth != 0 ? `
                                    <small class="text-${growthClass}">
                                        <i class="fas fa-${growthIcon}"></i>
                                        ${Math.abs(kpi.growth)}%
                                    </small>
                                ` : ''}
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-chart-line fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    });

    kpiContainer.innerHTML = html;
}

function generateReport(route, format) {
    const startDate = document.getElementById('startDate').value;
    const endDate = document.getElementById('endDate').value;

    const url = new URL(window.location.origin + route);
    url.searchParams.set('start_date', startDate);
    url.searchParams.set('end_date', endDate);
    url.searchParams.set('format', format);

    if (format === 'view') {
        window.open(url.toString(), '_blank');
    } else {
        // Create a temporary form to submit for file download
        const form = document.createElement('form');
        form.method = 'GET';
        form.action = url.toString();
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }
}

// Date range presets
function setDateRange(preset) {
    const now = new Date();
    let startDate, endDate;

    switch(preset) {
        case 'today':
            startDate = endDate = now.toISOString().split('T')[0];
            break;
        case 'yesterday':
            const yesterday = new Date(now);
            yesterday.setDate(yesterday.getDate() - 1);
            startDate = endDate = yesterday.toISOString().split('T')[0];
            break;
        case 'this_week':
            const startOfWeek = new Date(now);
            startOfWeek.setDate(now.getDate() - now.getDay() + 1);
            startDate = startOfWeek.toISOString().split('T')[0];
            endDate = now.toISOString().split('T')[0];
            break;
        case 'this_month':
            startDate = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().split('T')[0];
            endDate = now.toISOString().split('T')[0];
            break;
        case 'last_30_days':
            const thirtyDaysAgo = new Date(now);
            thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
            startDate = thirtyDaysAgo.toISOString().split('T')[0];
            endDate = now.toISOString().split('T')[0];
            break;
    }

    document.getElementById('startDate').value = startDate;
    document.getElementById('endDate').value = endDate;
    refreshDashboard();
}
</script>
@endsection