BEKRÆFTELSE AF DIN BOOKING
{{ strtoupper($branding['business_name'] ?? 'FIRMAFRISØR') }}

Kære {{ $customer->first_name ?? 'kunde' }},

Tak for din booking! Vi ser frem til at se dig og give dig den bedste behandling.

---
DIT BESØG ER BEKRÆFTET
---

Booking nummer: {{ $booking->booking_number }}
Service: {{ $service->name ?? 'N/A' }}
@if($service->description)
Beskrivelse: {{ $service->description }}
@endif

Dato: {{ $booking->start_time->format('l, j. F Y') }}
Tid: {{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}
Varighed: {{ $booking->duration_minutes ?? $service->duration_minutes ?? 'N/A' }} minutter

@if($staff)
Frisør: {{ $staff->first_name }} {{ $staff->last_name }}
@endif

@if($location)
Location: {{ $location->name }}
@if($location->address)
Adresse: {{ $location->address }}
@endif
@if($location->postal_code || $location->city)
{{ $location->postal_code }} {{ $location->city }}
@endif
@endif

@if($booking->total_amount > 0)
Pris: {{ number_format($booking->total_amount, 0) }} DKK
@endif

@if($booking->customer_notes)
Dine noter: {{ $booking->customer_notes }}
@endif

---
HANDLINGER
---

Ændre tid: {{ $rescheduleUrl }}
Afbestil: {{ $cancellationUrl }}

KALENDER INVITATION
En kalender invitation er vedhæftet denne email. Åbn vedhæftningen for at tilføje besøget til din kalender.

---
VIGTIG INFORMATION
---

@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'])
AFBESTILLINGSPOLITIK:
{{ $branding['cancellation_policy'] }}
@endif

FORBEREDELSE TIL DIT BESØG:
- Kom gerne 5-10 minutter før din tid
- Medbring evt. inspiration billeder
@if($service->preparation_instructions)
- {{ $service->preparation_instructions }}
@endif
- Kontakt os ved spørgsmål eller hvis du bliver forsinket

@if($location && ($location->phone || $location->email))
HAR DU SPØRGSMÅL?
@if($location->phone)
Telefon: {{ $location->phone }}
@endif
@if($location->email)
Email: {{ $location->email }}
@endif
@endif

Vi glæder os til at se dig!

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
@if(isset($branding['website']) && $branding['website'])
Website: {{ $branding['website'] }}
@endif