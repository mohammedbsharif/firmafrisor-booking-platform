@extends('emails.layouts.base')

@section('content')
<h1 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 20px 0; font-size: 24px; text-align: center;">
    💖 Tak for dit besøg!
</h1>

<p style="font-size: 16px; margin-bottom: 20px;">
    Kære {{ $customer->first_name ?? 'kunde' }},
</p>

<p style="font-size: 16px; margin-bottom: 25px;">
    Tak for dit besøg hos os! Vi håber du er tilfreds med din behandling og dit nye look.
</p>

<!-- Visit Summary Card -->
<div class="booking-card">
    <div class="booking-header">
        ✨ Dit nylige besøg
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
        <span class="detail-value">{{ $booking->start_time->format('l, j. F Y') }}</span>
    </div>

    @if($staff)
    <div class="booking-detail">
        <span class="detail-label">👩‍💼 Frisør:</span>
        <span class="detail-value">{{ $staff->first_name }} {{ $staff->last_name }}</span>
    </div>
    @endif

    @if($booking->service_completed_at)
    <div class="booking-detail">
        <span class="detail-label">✅ Afsluttet:</span>
        <span class="detail-value">{{ $booking->service_completed_at->format('H:i') }}</span>
    </div>
    @endif
</div>

<!-- Feedback Request -->
<div style="background-color: #f0f9ff; border: 2px solid {{ $branding['primary_color'] ?? '#2563eb' }}; border-radius: 12px; padding: 25px; margin: 25px 0; text-align: center;">
    <h3 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 15px 0;">
        ⭐ Hvordan var dit besøg?
    </h3>
    <p style="font-size: 16px; margin-bottom: 20px;">
        Din feedback hjælper os med at blive endnu bedre. Det tager kun 2 minutter!
    </p>

    <a href="{{ $feedbackUrl }}" class="btn btn-primary" style="font-size: 18px; padding: 16px 32px;">
        ⭐ Giv feedback
    </a>

    <p style="font-size: 14px; color: #6b7280; margin-top: 15px;">
        Del din oplevelse og hjælp andre kunder
    </p>
</div>

<!-- Aftercare Instructions -->
@if($aftercareInstructions)
<div style="background-color: #ecfdf5; border: 1px solid #10b981; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #065f46;">💡 Efterbehandling</h4>
    <p style="margin: 0; color: #065f46;">{{ $aftercareInstructions }}</p>
</div>
@else
<div style="background-color: #ecfdf5; border: 1px solid #10b981; padding: 15px; border-radius: 8px; margin: 20px 0;">
    <h4 style="margin: 0 0 10px 0; color: #065f46;">💡 Generelle råd efter behandling</h4>
    <ul style="margin: 0; padding-left: 20px; color: #065f46;">
        <li>Undgå at vaske håret de første 24 timer efter farvning</li>
        <li>Brug produkter der passer til din hårtype</li>
        <li>Book din næste tid i god tid</li>
        <li>Kontakt os hvis du har spørgsmål</li>
    </ul>
</div>
@endif

<!-- Book Next Appointment -->
<hr class="divider">

<div style="text-align: center; margin: 30px 0;">
    <h3 style="color: {{ $branding['primary_color'] ?? '#2563eb' }}; margin: 0 0 15px 0;">
        📅 Book din næste tid
    </h3>
    <p style="font-size: 16px; margin-bottom: 20px;">
        @if($staff)
            {{ $staff->first_name }} og resten af teamet ser frem til at se dig igen!
        @else
            Vi ser frem til at se dig igen snart!
        @endif
    </p>

    <a href="{{ $rebookUrl }}" class="btn btn-secondary" style="font-size: 18px; padding: 16px 32px;">
        📝 Book næste besøg
    </a>

    <p style="font-size: 14px; color: #6b7280; margin-top: 15px;">
        @if($staff)
            Book direkte med {{ $staff->first_name }} eller vælg en anden frisør
        @else
            Vælg den tid og frisør der passer dig bedst
        @endif
    </p>
</div>

<!-- Loyalty Program / Special Offers -->
@if(isset($branding['loyalty_program_text']) && $branding['loyalty_program_text'])
<div class="success">
    <strong>🎁 Loyalitetsprogram</strong><br>
    {{ $branding['loyalty_program_text'] }}
</div>
@endif

@if(isset($branding['special_offer_text']) && $branding['special_offer_text'])
<div style="background-color: #fef3c7; border: 1px solid #f59e0b; padding: 15px; border-radius: 8px; margin: 20px 0; text-align: center;">
    <strong>🎁 Særligt tilbud til dig</strong><br>
    {{ $branding['special_offer_text'] }}
</div>
@endif

<!-- Social Media Follow -->
@if(isset($branding['social_media']) && !empty($branding['social_media']))
<div style="text-align: center; margin: 30px 0;">
    <h4 style="margin: 0 0 15px 0; color: {{ $branding['text_color'] ?? '#1f2937' }};">
        📱 Følg os på sociale medier
    </h4>
    <p style="font-size: 14px; margin-bottom: 15px; color: #6b7280;">
        Se inspiration, tips og eksempler på vores arbejde
    </p>
    <div style="text-align: center;">
        @foreach($branding['social_media'] as $platform => $social)
            <a href="{{ $social['url'] }}" style="display: inline-block; margin: 0 10px; padding: 8px 16px; background-color: {{ $branding['primary_color'] ?? '#2563eb' }}; color: white; text-decoration: none; border-radius: 6px; font-size: 14px;">
                {{ $social['name'] }}
            </a>
        @endforeach
    </div>
</div>
@endif

<!-- Contact Information -->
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
    Tak fordi du valgte os!<br>
    <strong>{{ $branding['business_name'] ?? 'Firmafrisør' }}</strong>
</p>

{!! app(\App\Services\BrandingService::class)->getEmailSignature($branding ?? []) !!}

<!-- Unsubscribe link -->
@if(isset($unsubscribeUrl))
<div style="text-align: center; margin-top: 30px; font-size: 12px; color: #9ca3af;">
    <a href="{{ $unsubscribeUrl }}" style="color: #9ca3af; text-decoration: underline;">
        Klik her hvis du ikke ønsker at modtage follow-up emails
    </a>
</div>
@endif
@endsection