<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Personal Data Export</title>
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
            background-color: #2c5aa0;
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
        .section {
            margin-bottom: 20px;
            padding: 15px;
            background-color: white;
            border-radius: 5px;
            border-left: 4px solid #2c5aa0;
        }
        .data-list {
            list-style: none;
            padding: 0;
        }
        .data-list li {
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }
        .data-list li:last-child {
            border-bottom: none;
        }
        .important-notice {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .footer {
            text-align: center;
            color: #666;
            font-size: 12px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }
        .attachment-info {
            background-color: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>🔒 Your Personal Data Export</h1>
        <p>GDPR Data Subject Request Response</p>
    </div>

    <div class="content">
        <p>Dear {{ $customerName }},</p>

        <p>Following your request for a copy of your personal data, we have prepared a complete export of all information we have stored about you in our booking system.</p>

        <div class="section">
            <h3>📋 Data Included in Your Export</h3>
            <ul class="data-list">
                @foreach($dataTypes as $type)
                    <li>✓ {{ $type }}</li>
                @endforeach
            </ul>
        </div>

        <div class="attachment-info">
            <h3>📎 Your Data Export</h3>
            <p><strong>File Format:</strong> JSON (JavaScript Object Notation)</p>
            <p><strong>Export Date:</strong> {{ $exportDate->format('F j, Y \a\t g:i A') }}</p>
            <p><strong>File Name:</strong> personal_data_export.json</p>
            <p>Your complete data export is attached to this email in a structured format that can be opened with any text editor or imported into other systems.</p>
        </div>

        <div class="important-notice">
            <h4>🛡️ Important Privacy Information</h4>
            <ul>
                <li><strong>Data Retention:</strong> We are required to retain your booking data for {{ $retentionPeriod }} days ({{ round($retentionPeriod / 365, 1) }} years) for accounting and legal purposes.</li>
                <li><strong>Secure Handling:</strong> Please handle this export securely as it contains your personal information.</li>
                <li><strong>Data Updates:</strong> This export reflects your data as of {{ $exportDate->format('F j, Y \a\t g:i A') }}. Any changes made after this time are not included.</li>
                <li><strong>Questions:</strong> If you have any questions about your data or this export, please contact us.</li>
            </ul>
        </div>

        <div class="section">
            <h3>🔄 Your Data Rights</h3>
            <p>Under GDPR, you have the following rights regarding your personal data:</p>
            <ul>
                <li><strong>Right to Access:</strong> You can request copies of your personal data (fulfilled by this export)</li>
                <li><strong>Right to Rectification:</strong> You can request correction of inaccurate data</li>
                <li><strong>Right to Erasure:</strong> You can request deletion of your data (subject to legal retention requirements)</li>
                <li><strong>Right to Restrict Processing:</strong> You can request limitation of how we use your data</li>
                <li><strong>Right to Data Portability:</strong> You can request transfer of your data to another service</li>
                <li><strong>Right to Object:</strong> You can object to certain types of data processing</li>
            </ul>
        </div>

        <div class="section">
            <h3>📞 Contact Information</h3>
            <p>If you have any questions about this data export or wish to exercise any of your data rights, please contact us:</p>
            <ul>
                <li><strong>Data Protection Officer:</strong> privacy@firmafrisor.dk</li>
                <li><strong>Support:</strong> support@firmafrisor.dk</li>
                <li><strong>Phone:</strong> +45 XX XX XX XX</li>
            </ul>
        </div>

        <p>Thank you for your request. We are committed to protecting your privacy and ensuring transparency about how we handle your personal data.</p>

        <p>Best regards,<br>
        Firmafrisør Team</p>
    </div>

    <div class="footer">
        <p>This email was sent in response to your GDPR data subject access request</p>
        <p>Generated on {{ now()->format('F j, Y \a\t g:i A') }}</p>
        <p>Firmafrisør Booking Platform - GDPR Compliant</p>
    </div>
</body>
</html>