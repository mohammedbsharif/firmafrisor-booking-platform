<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $salon ? $salon->name : 'Test Hair Salon' }} - Book tid online</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.6;
            color: #333;
            background: #f8f9fa;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem 0;
            text-align: center;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .hero h1 {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .hero p {
            font-size: 1.2rem;
            opacity: 0.9;
        }

        .book-btn {
            display: inline-block;
            background: #28a745;
            color: white;
            padding: 15px 30px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: bold;
            margin-top: 2rem;
            transition: transform 0.2s;
        }

        .book-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(40, 167, 69, 0.3);
        }

        .section {
            padding: 4rem 0;
        }

        .section-title {
            text-align: center;
            font-size: 2.5rem;
            margin-bottom: 3rem;
            color: #333;
        }

        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .service-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }

        .service-card:hover {
            transform: translateY(-5px);
        }

        .service-name {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 1rem;
            color: #667eea;
        }

        .service-price {
            font-size: 1.8rem;
            font-weight: bold;
            color: #28a745;
            margin-bottom: 0.5rem;
        }

        .service-duration {
            color: #666;
            font-size: 0.9rem;
        }

        .staff-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .staff-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .staff-name {
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
            color: #333;
        }

        .staff-speciality {
            color: #667eea;
            font-style: italic;
        }

        .info-section {
            background: white;
            margin: 2rem 0;
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .status-badge {
            background: #28a745;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            display: inline-block;
            margin-bottom: 1rem;
        }

        .footer {
            background: #333;
            color: white;
            text-align: center;
            padding: 2rem 0;
            margin-top: 4rem;
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <div class="hero">
                <h1>💈 {{ $salon ? $salon->name : 'Test Hair Salon' }}</h1>
                <p>Book din næste frisørtime online - nemt og hurtigt</p>
                <a href="/book" class="book-btn">📅 Book tid nu</a>
            </div>
        </div>
    </header>

    <section class="section">
        <div class="container">
            <div class="info-section">
                <div class="status-badge">✅ Online booking aktiv</div>
                <h3>Velkommen til vores online booking system!</h3>
                <p>Du er nu på <strong>{{ $salon ? $salon->name : 'Test Hair Salon' }}</strong> booking platformen.
                Dette er en multi-tenant booking løsning, hvor hver frisørsalon har sin egen subdomain og database.</p>

                <div style="margin-top: 20px; padding: 15px; background: #e7f3ff; border-radius: 10px; border-left: 4px solid #007bff;">
                    <strong>🏪 Salon Information:</strong><br>
                    <strong>Navn:</strong> {{ $salon ? $salon->name : 'Test Hair Salon' }}<br>
                    <strong>Status:</strong> {{ $salon ? ucfirst($salon->status) : 'Active' }}<br>
                    <strong>Database:</strong> {{ $salon ? $salon->database : 'tenant_test_salon' }}<br>
                    <strong>Domain:</strong> test-salon.localhost:8000
                </div>
            </div>

            <h2 class="section-title">Vores Services</h2>
            <div class="services-grid">
                @foreach($services as $service)
                <div class="service-card">
                    <div class="service-name">{{ $service['name'] }}</div>
                    <div class="service-price">{{ $service['price'] }} kr</div>
                    <div class="service-duration">{{ $service['duration'] }} minutter</div>
                </div>
                @endforeach
            </div>

            <h2 class="section-title">Vores Team</h2>
            <div class="staff-grid">
                @foreach($staff as $member)
                <div class="staff-card">
                    <div class="staff-name">{{ $member['name'] }}</div>
                    <div class="staff-speciality">{{ $member['speciality'] }}</div>
                </div>
                @endforeach
            </div>
        </div>
    </section>

    <footer class="footer">
        <div class="container">
            <p>&copy; 2025 {{ $salon ? $salon->name : 'Test Hair Salon' }} - Powered by Firmafrisør Booking Platform</p>
            <p style="font-size: 0.9rem; opacity: 0.7; margin-top: 0.5rem;">
                Multi-tenant booking system med GDPR compliance og 2FA sikkerhed
            </p>
        </div>
    </footer>
</body>
</html>