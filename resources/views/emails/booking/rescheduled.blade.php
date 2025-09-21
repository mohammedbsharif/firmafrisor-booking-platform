@extends('emails.layouts.base')

@section('content')
<h1 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 20px 0; font-size: 24px; text-align: center;">
    🔄 Din booking er ændret
</h1>

<p style="font-size: 16px; margin-bottom: 20px;">
    Hej {{ $customer->first_name ?? 'kunde' }},
</p>

<p style="font-size: 16px; margin-bottom: 25px;">
    Din booking er blevet ændret til en ny tid. Her er dine opdaterede detaljer:
</p>

<!-- Time Change Comparison -->
<div style="background-color: #fef3c7; border: 2px solid #f59e0b; border-radius: 12px; padding: 20px; margin: 25px 0;">
    <h3 style="color: #92400e; margin: 0 0 15px 0; text-align: center;">
        ⏰ Ændring af tid
    </h3>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
        <div style="flex: 1; text-align: center;">
            <h4 style="margin: 0 0 5px 0; color: #dc2626;">❌ Tidligere tid</h4>
            <p style="margin: 0; font-size: 14px; color: #7f1d1d;">
                {{ $originalStartTime->format('l, j. F Y') }}<br>
                {{ $originalStartTime->format('H:i') }} - {{ $originalEndTime->format('H:i') }}
            </p>
        </div>

        <div style="margin: 0 20px; color: #f59e0b; font-size: 24px;">→</div>

        <div style="flex: 1; text-align: center;">
            <h4 style="margin: 0 0 5px 0; color: #059669;">✅ Ny tid</h4>
            <p style="margin: 0; font-size: 16px; color: #064e3b; font-weight: bold;">
                {{ $newStartTime->format('l, j. F Y') }}<br>
                {{ $newStartTime->format('H:i') }} - {{ $newEndTime->format('H:i') }}
            </p>
        </div>
    </div>
</div>

<!-- Updated Booking Details Card -->
<div class="booking-card">
    <div class="booking-header">
        📅 Opdaterede booking detaljer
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
        <span class="detail-label">📅 Ny dato:</span>
        <span class="detail-value highlight-time">{{ $newStartTime->format('l, j. F Y') }}</span>
    </div>

    <div class="booking-detail">
        <span class="detail-label">🕐 Ny tid:</span>
        <span class="detail-value highlight-time">{{ $newStartTime->format('H:i') }} - {{ $newEndTime->format('H:i') }}</span>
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
</div>

<!-- Action Buttons -->
<div class="action-buttons">
    @if($booking->canBeRescheduled())
        <a href="{{ $rescheduleUrl }}" class="btn btn-secondary">
            🔄 Ændre igen
        </a>
    @endif

    @if($booking->canBeCancelled())
        <a href="{{ $cancellationUrl }}" class="btn btn-outline">
            ❌ Afbestil
        </a>
    @endif
</div>

<!-- Calendar Update Notice -->
<div class="success" style="text-align: center;">
    📅 <strong>Opdateret kalender invitation vedhæftet</strong><br>
    Åbn vedhæftningen for at opdatere besøget i din kalender
</div>

<!-- Important Reminders -->
<hr class="divider">

<div style="background-color: #f0f9ff; border: 1px solid #0ea5e9; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #0c4a6e;">💡 Husk for dit ændrede besøg:</h4>
    <ul style="margin: 0; padding-left: 20px; color: #0c4a6e;">
        <li><strong>Opdater din kalender</strong> med den nye tid</li>
        <li>Kom gerne 5-10 minutter før den nye tid</li>
        <li>Kontakt os hvis du har spørgsmål til ændringen</li>
        @if($service->preparation_instructions)
            <li>{{ $service->preparation_instructions }}</li>
        @endif
    </ul>
</div>

<!-- Cancellation Policy -->
@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'] && $booking->canBeCancelled())
<div class="warning">
    <strong>⚠️ Afbestillingspolitik:</strong><br>
    {{ $branding['cancellation_policy'] }}
</div>
@endif

<!-- Contact Information -->
@if($location && ($location->phone || $location->email))
<div style="text-align: center; margin: 25px 0;">
    <h4 style="margin: 0 0 10px 0; color: {{ $branding['text_color'] ?? '#1f2937' }};">
        Spørgsmål til ændringen?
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
    Tak for din forståelse. Vi ser frem til dit besøg på det nye tidspunkt!<br>
    <strong>{{ $branding['business_name'] ?? 'Firmafrisør' }}</strong>
</p>

{!! app(\App\Services\BrandingService::class)->getEmailSignature($branding ?? []) !!}
@endsection