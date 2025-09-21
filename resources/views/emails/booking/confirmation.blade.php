@extends('emails.layouts.base')

@section('content')
<h1 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 20px 0; font-size: 24px; text-align: center;">
    Bekræftelse af din booking
</h1>

<p style="font-size: 16px; margin-bottom: 20px;">
    Kære {{ $customer->first_name ?? 'kunde' }},
</p>

<p style="font-size: 16px; margin-bottom: 25px;">
    Tak for din booking! Vi ser frem til at se dig og give dig den bedste behandling.
</p>

<!-- Booking Details Card -->
<div class="booking-card">
    <div class="booking-header">
        📅 Dit besøg er bekræftet
    </div>

    <div class="booking-detail">
        <span class="detail-label">📋 Booking nummer:</span>
        <span class="detail-value"><strong>{{ $booking->booking_number }}</strong></span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">💇 Service:</span>
        <span class="detail-value">{{ $service->name ?? 'N/A' }}</span>
    </div>

    @if($service->description)
    <div class="booking-detail">
        <span class="detail-label">📝 Beskrivelse:</span>
        <span class="detail-value">{{ $service->description }}</span>
    </div>
    @endif

    <div class="booking-detail">
        <span class="detail-label">📅 Dato:</span>
        <span class="detail-value highlight-time">{{ $booking->start_time->format('l, j. F Y') }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">🕐 Tid:</span>
        <span class="detail-value highlight-time">{{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">⏱️ Varighed:</span>
        <span class="detail-value">{{ $booking->duration_minutes ?? $service->duration_minutes ?? 'N/A' }} minutter</span>
    </div>

    @if($staff)
    <div class="booking-detail">
        <span class="detail-label">👩‍💼 Frisør:</span>
        <span class="detail-value">{{ $staff->first_name }} {{ $staff->last_name }}</span>
    </div>
    @endif

    @if($location)
    <div class="booking-detail">
        <span class="detail-label">📍 Location:</span>
        <span class="detail-value">
            {{ $location->name }}<br>
            @if($location->address)
                {{ $location->address }}<br>
            @endif
            @if($location->postal_code || $location->city)
                {{ $location->postal_code }} {{ $location->city }}
            @endif
        </span>
    </div>
    @endif

    @if($booking->total_amount > 0)
    <div class="booking-detail">
        <span class="detail-label">💰 Pris:</span>
        <span class="detail-value"><strong>{{ number_format($booking->total_amount, 0) }} DKK</strong></span>
    </div>
    @endif

    @if($booking->customer_notes)
    <div class="booking-detail">
        <span class="detail-label">📝 Dine noter:</span>
        <span class="detail-value">{{ $booking->customer_notes }}</span>
    </div>
    @endif
</div>

<!-- Action Buttons -->
<div class="action-buttons">
    <a href="{{ $rescheduleUrl }}" class="btn btn-secondary">
        🔄 Ændre tid
    </a>

    <a href="{{ $cancellationUrl }}" class="btn btn-outline">
        ❌ Afbestil
    </a>
</div>

<!-- Calendar Attachment Notice -->
<div class="success" style="text-align: center;">
    📅 <strong>Kalender invitation vedhæftet</strong><br>
    Åbn vedhæftningen for at tilføje besøget til din kalender
</div>

<!-- Important Information -->
<hr class="divider">

<h3 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 20px 0 15px 0;">
    Vigtig information
</h3>

@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'])
<div class="warning">
    <strong>⚠️ Afbestillingspolitik:</strong><br>
    {{ $branding['cancellation_policy'] }}
</div>
@endif

<div style="background-color: #f0f9ff; border: 1px solid #0ea5e9; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #0c4a6e;">💡 Forberedelse til dit besøg:</h4>
    <ul style="margin: 0; padding-left: 20px; color: #0c4a6e;">
        <li>Kom gerne 5-10 minutter før din tid</li>
        <li>Medbring evt. inspiration billeder</li>
        @if($service->preparation_instructions)
            <li>{{ $service->preparation_instructions }}</li>
        @endif
        <li>Kontakt os ved spørgsmål eller hvis du bliver forsinket</li>
    </ul>
</div>

@if($location && ($location->phone || $location->email))
<div style="text-align: center; margin: 25px 0;">
    <h4 style="margin: 0 0 10px 0; color: {{ $branding['text_color'] ?? '#1f2937' }};">
        Har du spørgsmål?
    </h4>
    <p style="margin: 0; font-size: 16px;">
        @if($location->phone)
            <a href="tel:{{ $location->phone }}" style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; text-decoration: none; font-weight: 600;">
                📞 {{ $location->phone }}
            </a>
        @endif
        @if($location->phone && $location->email)
            <br>
        @endif
        @if($location->email)
            <a href="mailto:{{ $location->email }}" style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; text-decoration: none; font-weight: 600;">
                ✉️ {{ $location->email }}
            </a>
        @endif
    </p>
</div>
@endif

<p style="font-size: 16px; text-align: center; margin: 30px 0;">
    Vi glæder os til at se dig!<br>
    <strong>{{ $branding['business_name'] ?? 'Firmafrisør' }}</strong>
</p>

{!! app(\App\Services\BrandingService::class)->getEmailSignature($branding ?? []) !!}
@endsection