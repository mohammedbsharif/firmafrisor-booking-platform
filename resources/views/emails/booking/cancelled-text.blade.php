DIN BOOKING ER AFBESTILT
{{ strtoupper($branding['business_name'] ?? 'FIRMAFRISØR') }}

Hej {{ $customer->first_name ?? 'kunde' }},

Din booking er blevet afbestilt. Vi beklager hvis dette skaber ulejlighed.

---
AFBESTILT BOOKING
---

Booking nummer: {{ $booking->booking_number }}
Service: {{ $service->name ?? 'N/A' }}

Oprindelig dato: {{ $booking->start_time->format('l, j. F Y') }}
Oprindelig tid: {{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}

@if($staff)
Frisør: {{ $staff->first_name }} {{ $staff->last_name }}
@endif

@if($location)
Location: {{ $location->name }}
@endif

@if($booking->total_amount > 0)
Pris: {{ number_format($booking->total_amount, 0) }} DKK
@endif

@if($reason)
Årsag: {{ $reason }}
@endif

Afbestilt: {{ $booking->cancelled_at->format('j. F Y \k\l H:i') }}

@if($booking->total_amount > 0 && $booking->payment_status === 'paid')

REFUNDERING:
@if($booking->payment_method === 'card')
Hvis du har betalt for denne booking, vil refunderingen automatisk blive behandlet tilbage til dit betalingskort inden for 3-5 arbejdsdage.
@else
Eventuel refundering vil blive behandlet i henhold til vores refunderingspolitik. Vi kontakter dig snarest angående dette.
@endif
@endif

---
BOOK EN NY TID
---

Vi vil gerne se dig igen snart! Book en ny tid når det passer dig.

Book ny tid: {{ $rebookUrl }}

KALENDER AFBESTILLING
En kalender afbestilling er vedhæftet denne email. Åbn vedhæftningen for at fjerne besøget fra din kalender.

@if($reason)

HVORFOR BLEV DIN BOOKING AFBESTILT?
{{ $reason }}
@endif

@if($location && ($location->phone || $location->email))

HAR DU SPØRGSMÅL?
Vi er klar til at hjælpe dig og finde en ny tid der passer dig.

@if($location->phone)
Telefon: {{ $location->phone }}
@endif
@if($location->email)
Email: {{ $location->email }}
@endif
@endif

@if(isset($branding['special_offer_text']) && $branding['special_offer_text'])

SÆRLIGT TILBUD:
{{ $branding['special_offer_text'] }}
@endif

Vi beklager ulejligheden og håber at se dig snart igen!

{{ $branding['business_name'] ?? 'Firmafrisør' }}
@if(isset($branding['address']) && $branding['address'])
{{ $branding['address'] }}
@endif
@if(isset($branding['contact_phone']) && $branding['contact_phone'])
Telefon: {{ $branding['contact_phone'] }}
@endif
@if(isset($branding['contact_email']) && $branding['contact_email'])
Email: {{ $branding['contact_email'] }}
@endif