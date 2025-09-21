DIN BOOKING ER ÆNDRET
{{ strtoupper($branding['business_name'] ?? 'FIRMAFRISØR') }}

Hej {{ $customer->first_name ?? 'kunde' }},

Din booking er blevet ændret til en ny tid. Her er dine opdaterede detaljer:

---
ÆNDRING AF TID
---

TIDLIGERE TID:
{{ $originalStartTime->format('l, j. F Y') }}
{{ $originalStartTime->format('H:i') }} - {{ $originalEndTime->format('H:i') }}

NY TID:
{{ $newStartTime->format('l, j. F Y') }}
{{ $newStartTime->format('H:i') }} - {{ $newEndTime->format('H:i') }}

---
OPDATEREDE BOOKING DETALJER
---

Booking nummer: {{ $booking->booking_number }}
Service: {{ $service->name ?? 'N/A' }}

Ny dato: {{ $newStartTime->format('l, j. F Y') }}
Ny tid: {{ $newStartTime->format('H:i') }} - {{ $newEndTime->format('H:i') }}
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

---
HANDLINGER
---

@if($booking->canBeRescheduled())
Ændre igen: {{ $rescheduleUrl }}
@endif

@if($booking->canBeCancelled())
Afbestil: {{ $cancellationUrl }}
@endif

KALENDER OPDATERING
En opdateret kalender invitation er vedhæftet denne email. Åbn vedhæftningen for at opdatere besøget i din kalender.

---
HUSK FOR DIT ÆNDREDE BESØG
---

- OPDATER DIN KALENDER med den nye tid
- Kom gerne 5-10 minutter før den nye tid
- Kontakt os hvis du har spørgsmål til ændringen
@if($service->preparation_instructions)
- {{ $service->preparation_instructions }}
@endif

@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'] && $booking->canBeCancelled())

AFBESTILLINGSPOLITIK:
{{ $branding['cancellation_policy'] }}
@endif

@if($location && ($location->phone || $location->email))

SPØRGSMÅL TIL ÆNDRINGEN?
@if($location->phone)
Telefon: {{ $location->phone }}
@endif
@if($location->email)
Email: {{ $location->email }}
@endif
@endif

Tak for din forståelse. Vi ser frem til dit besøg på det nye tidspunkt!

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