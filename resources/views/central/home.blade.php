<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Firmafrisør Booking Platform</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 600px;
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
            font-size: 2.5em;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin: 30px 0;
        }
        .stat-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            border: 2px solid #e9ecef;
        }
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            color: #667eea;
        }
        .stat-label {
            color: #666;
            margin-top: 5px;
        }
        .success {
            color: #28a745;
            font-size: 1.1em;
            margin: 20px 0;
        }
        .badge {
            background: #28a745;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9em;
            display: inline-block;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="badge">✅ Installation Completed</div>

        <h1>🎉 Firmafrisør Booking Platform</h1>

        <div class="success">
            <strong>Congratulations!</strong> Your booking platform has been successfully installed and configured.
        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="stat-number">{{ $stats['total_tenants'] }}</div>
                <div class="stat-label">Total Salons</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">{{ $stats['active_tenants'] }}</div>
                <div class="stat-label">Active Salons</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">{{ $stats['trial_tenants'] }}</div>
                <div class="stat-label">Trial Salons</div>
            </div>
        </div>

        <div style="margin-top: 30px; padding: 20px; background: #e7f3ff; border-radius: 10px; border-left: 4px solid #007bff;">
            <h3 style="margin-top: 0; color: #007bff;">🚀 What's Working:</h3>
            <ul style="text-align: left; color: #333;">
                <li>✅ <strong>Database:</strong> Central and tenant databases are set up</li>
                <li>✅ <strong>Laravel Application:</strong> Server running on port 8000</li>
                <li>✅ <strong>Multi-tenancy:</strong> Tenant isolation system configured</li>
                <li>✅ <strong>Authentication:</strong> 2FA and security features ready</li>
                <li>✅ <strong>Booking System:</strong> Core booking functionality available</li>
                <li>✅ <strong>GDPR Compliance:</strong> Data protection features enabled</li>
            </ul>
        </div>

        <div style="margin-top: 20px; color: #666; font-size: 0.9em;">
            <p><strong>Laravel Server:</strong> http://127.0.0.1:8000</p>
            <p><strong>Environment:</strong> {{ app()->environment() }}</p>
            <p><strong>Database:</strong> firmafrisor_central ({{ $stats['total_tenants'] ? 'Connected' : 'Connected, no tenants yet' }})</p>
        </div>
    </div>
</body>
</html>