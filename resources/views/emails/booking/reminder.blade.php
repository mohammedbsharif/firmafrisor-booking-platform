@extends('emails.layouts.base')

@section('content')
@php
    $timeframe = $hoursUntil <= 2 ? 'snart' : 'i morgen';
    $icon = $hoursUntil <= 2 ? '⏰' : '📅';
@endphp

<h1 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 20px 0; font-size: 24px; text-align: center;">
    {{ $icon }} Påmindelse: Dit besøg {{ $timeframe }}
</h1>

<p style="font-size: 16px; margin-bottom: 20px;">
    Hej {{ $customer->first_name ?? 'kunde' }},
</p>

<p style="font-size: 16px; margin-bottom: 25px;">
    @if($hoursUntil <= 2)
        Dit frisørbesøg er om <strong>{{ $hoursUntil }} timer</strong>!
        Vi ser frem til at se dig snart.
    @else
        Dette er en påmindelse om dit frisørbesøg i morgen.
        Vi glæder os til at se dig!
    @endif
</p>

<!-- Booking Details Card -->
<div class="booking-card">
    <div class="booking-header">
        {{ $icon }} Dit kommende besøg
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
        <span class="detail-label">📅 Dato:</span>
        <span class="detail-value highlight-time">{{ $booking->start_time->format('l, j. F Y') }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">🕐 Tid:</span>
        <span class="detail-value highlight-time">{{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}</span>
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
</div>

<!-- Quick Actions -->
<div class="action-buttons">
    @if(isset($directionsUrl) && $directionsUrl)
        <a href="{{ $directionsUrl }}" class="btn btn-primary">
            🗺️ Få vejvisning
        </a>
    @endif

    @if($booking->canBeRescheduled())
        <a href="{{ $rescheduleUrl }}" class="btn btn-secondary">
            🔄 Ændre tid
        </a>
    @endif

    @if($booking->canBeCancelled())
        <a href="{{ $cancellationUrl }}" class="btn btn-outline">
            ❌ Afbestil
        </a>
    @endif
</div>

<!-- Time-specific reminders -->
@if($hoursUntil <= 2)
    <div class="warning" style="text-align: center;">
        ⏰ <strong>Dit besøg starter om {{ $hoursUntil }} timer</strong><br>
        Husk at komme 5-10 minutter før tid
    </div>
@else
    <div class="success" style="text-align: center;">
        📅 <strong>Dit besøg er i morgen</strong><br>
        Sæt evt. alarm, så du ikke glemmer det
    </div>
@endif

<!-- Preparation Tips -->
<hr class="divider">

<div style="background-color: #f0f9ff; border: 1px solid #0ea5e9; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #0c4a6e;">💡 Før dit besøg:</h4>
    <ul style="margin: 0; padding-left: 20px; color: #0c4a6e;">
        @if($hoursUntil <= 2)
            <li><strong>Kom til tiden</strong> - dit besøg starter om {{ $hoursUntil }} timer</li>
        @else
            <li><strong>Sæt alarm</strong> så du husker dit besøg i morgen</li>
        @endif
        <li>Kom gerne 5-10 minutter før tid</li>
        <li>Medbring evt. inspiration billeder</li>
        @if($service->preparation_instructions)
            <li>{{ $service->preparation_instructions }}</li>
        @endif
        <li>Kontakt os hvis du bliver forsinket</li>
    </ul>
</div>

<!-- Cancellation Policy Reminder -->
@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'] && $booking->canBeCancelled())
    <div class="warning">
        <strong>⚠️ Afbestilling:</strong><br>
        {{ $branding['cancellation_policy'] }}
    </div>
@endif

<!-- Contact Information -->
@if($location && ($location->phone || $location->email))
<div style="text-align: center; margin: 25px 0;">
    <h4 style="margin: 0 0 10px 0; color: {{ $branding['text_color'] ?? '#1f2937' }};">
        Spørgsmål eller løbende senere?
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
    @if($hoursUntil <= 2)
        Vi ser dig snart!
    @else
        Vi glæder os til at se dig i morgen!
    @endif
    <br>
    <strong>{{ $branding['business_name'] ?? 'Firmafrisør' }}</strong>
</p>

{!! app(\App\Services\BrandingService::class)->getEmailSignature($branding ?? []) !!}
@endsection