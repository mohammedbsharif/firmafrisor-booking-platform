@extends('emails.layouts.base')

@section('content')
<h1 style="color: #dc2626; margin: 0 0 20px 0; font-size: 24px; text-align: center;">
    ❌ Din booking er afbestilt
</h1>

<p style="font-size: 16px; margin-bottom: 20px;">
    Hej {{ $customer->first_name ?? 'kunde' }},
</p>

<p style="font-size: 16px; margin-bottom: 25px;">
    Din booking er blevet afbestilt. Vi beklager hvis dette skaber ulejlighed.
</p>

<!-- Cancelled Booking Details Card -->
<div style="background-color: #fee2e2; border: 2px solid #dc2626; border-radius: 12px; padding: 25px; margin: 25px 0;">
    <div style="color: #dc2626; font-size: 20px; font-weight: bold; margin-bottom: 15px; text-align: center;">
        ❌ Afbestilt booking
    </div>

    <div class="booking-detail">
        <span class="detail-label">📋 Booking nummer:</span>
        <span class="detail-value"><strong>{{ $booking->booking_number }}</strong></span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">💇 Service:</span>
        <span class="detail-value">{{ $service->name ?? 'N/A' }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">📅 Oprindelig dato:</span>
        <span class="detail-value">{{ $booking->start_time->format('l, j. F Y') }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">🕐 Oprindelig tid:</span>
        <span class="detail-value">{{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}</span>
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
        <span class="detail-value">{{ $location->name }}</span>
    </div>
    @endif

    @if($booking->total_amount > 0)
    <div class="booking-detail">
        <span class="detail-label">💰 Pris:</span>
        <span class="detail-value">{{ number_format($booking->total_amount, 0) }} DKK</span>
    </div>
    @endif

    @if($reason)
    <div class="booking-detail">
        <span class="detail-label">📝 Årsag:</span>
        <span class="detail-value">{{ $reason }}</span>
    </div>
    @endif

    <div class="booking-detail">
        <span class="detail-label">🕐 Afbestilt:</span>
        <span class="detail-value">{{ $booking->cancelled_at->format('j. F Y \k\l H:i') }}</span>
    </div>
</div>

<!-- Refund Information -->
@if($booking->total_amount > 0 && $booking->payment_status === 'paid')
<div style="background-color: #f0f9ff; border: 1px solid #0ea5e9; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #0c4a6e;">💳 Refundering</h4>
    <p style="margin: 0; color: #0c4a6e;">
        @if($booking->payment_method === 'card')
            Hvis du har betalt for denne booking, vil refunderingen automatisk blive behandlet tilbage til dit betalingskort inden for 3-5 arbejdsdage.
        @else
            Eventuel refundering vil blive behandlet i henhold til vores refunderingspolitik. Vi kontakter dig snarest angående dette.
        @endif
    </p>
</div>
@endif

<!-- Rebook Section -->
<hr class="divider">

<div style="text-align: center; margin: 30px 0;">
    <h3 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 15px 0;">
        📅 Book en ny tid
    </h3>
    <p style="font-size: 16px; margin-bottom: 20px;">
        Vi vil gerne se dig igen snart! Book en ny tid når det passer dig.
    </p>

    <a href="{{ $rebookUrl }}" class="btn btn-primary" style="font-size: 18px; padding: 16px 32px;">
        📝 Book ny tid
    </a>
</div>

<!-- Calendar Cancellation Notice -->
<div style="background-color: #f3f4f6; border: 1px solid #9ca3af; padding: 15px; border-radius: 8px; margin: 20px 0; text-align: center;">
    📅 <strong>Kalender afbestilling vedhæftet</strong><br>
    Åbn vedhæftningen for at fjerne besøget fra din kalender
</div>

<!-- Why did this happen section -->
@if($reason)
<div style="background-color: #fef3c7; border: 1px solid #f59e0b; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #92400e;">ℹ️ Hvorfor blev din booking afbestilt?</h4>
    <p style="margin: 0; color: #92400e;">{{ $reason }}</p>
</div>
@endif

<!-- Contact Information -->
@if($location && ($location->phone || $location->email))
<div style="text-align: center; margin: 25px 0;">
    <h4 style="margin: 0 0 10px 0; color: {{ $branding['text_color'] ?? '#1f2937' }};">
        Har du spørgsmål?
    </h4>
    <p style="margin: 0; font-size: 16px;">
        Vi er klar til at hjælpe dig og finde en ny tid der passer dig.
    </p>
    <p style="margin: 10px 0 0 0; font-size: 16px;">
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

<!-- Special Offers (Optional) -->
@if(isset($branding['special_offer_text']) && $branding['special_offer_text'])
<div class="success">
    <strong>🎁 Særligt tilbud</strong><br>
    {{ $branding['special_offer_text'] }}
</div>
@endif

<p style="font-size: 16px; text-align: center; margin: 30px 0;">
    Vi beklager ulejligheden og håber at se dig snart igen!<br>
    <strong>{{ $branding['business_name'] ?? 'Firmafrisør' }}</strong>
</p>

{!! app(\App\Services\BrandingService::class)->getEmailSignature($branding ?? []) !!}
@endsection