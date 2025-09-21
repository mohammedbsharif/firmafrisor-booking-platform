<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register Your Salon - Firmafrisør</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }

        .logo {
            text-align: center;
            font-size: 2rem;
            color: #667eea;
            margin-bottom: 30px;
        }

        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 30px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }

        input[type="text"],
        input[type="email"],
        input[type="tel"],
        input[type="password"],
        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        .btn {
            width: 100%;
            padding: 15px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
            margin-top: 20px;
        }

        .btn:hover {
            background: #5a6fd8;
        }

        .links {
            text-align: center;
            margin-top: 20px;
        }

        .links a {
            color: #667eea;
            text-decoration: none;
            margin: 0 10px;
        }

        .links a:hover {
            text-decoration: underline;
        }

        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .info-box {
            background: #e7f3ff;
            border: 1px solid #b6d7ff;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .info-box h3 {
            color: #0066cc;
            margin-bottom: 10px;
        }

        .features-list {
            list-style: none;
            padding: 0;
        }

        .features-list li {
            padding: 5px 0;
            color: #333;
        }

        .features-list li::before {
            content: "✓ ";
            color: #28a745;
            font-weight: bold;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">💇‍♀️ Firmafrisør</div>

        <h1>Register Your Salon</h1>

        <div class="info-box">
            <h3>🎉 Start Your Free Trial Today!</h3>
            <ul class="features-list">
                <li>30-day free trial - no credit card required</li>
                <li>Complete booking system with online payments</li>
                <li>GDPR compliant customer data protection</li>
                <li>Email confirmations and reminders</li>
                <li>Staff scheduling and service management</li>
                <li>Custom booking page at yoursalon.firmafrisor.dk</li>
            </ul>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('tenant.store') }}">
            @csrf

            <div class="form-row">
                <div class="form-group">
                    <label for="salon_name">Salon Name *</label>
                    <input type="text" id="salon_name" name="salon_name" value="{{ old('salon_name') }}" required placeholder="Frisør Hansen">
                </div>

                <div class="form-group">
                    <label for="slug">URL Slug *</label>
                    <input type="text" id="slug" name="slug" value="{{ old('slug') }}" required placeholder="frisor-hansen">
                    <small style="color: #666;">Your booking URL will be: <strong>yourslug.firmafrisor.dk</strong></small>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="owner_name">Owner Name *</label>
                    <input type="text" id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required placeholder="Lars Hansen">
                </div>

                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required placeholder="lars@frisorhansen.dk">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone Number *</label>
                    <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" required placeholder="+45 12 34 56 78">
                </div>

                <div class="form-group">
                    <label for="city">City *</label>
                    <input type="text" id="city" name="city" value="{{ old('city') }}" required placeholder="København">
                </div>
            </div>

            <div class="form-group">
                <label for="address">Full Address</label>
                <input type="text" id="address" name="address" value="{{ old('address') }}" placeholder="Hovedgade 123, 1000 København">
            </div>

            <div class="form-group">
                <label for="description">Salon Description</label>
                <textarea id="description" name="description" placeholder="Tell customers about your salon, specialties, and what makes you unique...">{{ old('description') }}</textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required placeholder="Minimum 8 characters">
                </div>

                <div class="form-group">
                    <label for="password_confirmation">Confirm Password *</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required placeholder="Repeat password">
                </div>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" name="accept_terms" required style="width: auto; margin-right: 10px;">
                    I accept the <a href="{{ route('gdpr.terms-of-service') }}" target="_blank">Terms of Service</a>
                    and <a href="{{ route('gdpr.privacy-policy') }}" target="_blank">Privacy Policy</a>
                </label>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" name="accept_marketing" style="width: auto; margin-right: 10px;">
                    I would like to receive marketing emails about new features and tips
                </label>
            </div>

            <button type="submit" class="btn">Create My Salon Account</button>
        </form>

        <div class="links">
            <a href="{{ route('home') }}">← Back to Home</a>
            <a href="{{ route('login') }}">Already have an account? Login</a>
        </div>
    </div>

    <script>
        // Auto-generate slug from salon name
        document.getElementById('salon_name').addEventListener('input', function() {
            const salonName = this.value;
            const slug = salonName
                .toLowerCase()
                .replace(/[æ]/g, 'ae')
                .replace(/[ø]/g, 'oe')
                .replace(/[å]/g, 'aa')
                .replace(/[^a-z0-9]/g, '-')
                .replace(/-+/g, '-')
                .replace(/^-|-$/g, '');

            document.getElementById('slug').value = slug;
        });
    </script>
</body>
</html>