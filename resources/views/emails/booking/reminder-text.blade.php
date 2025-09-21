@php
    $timeframe = $hoursUntil <= 2 ? 'SNART' : 'I MORGEN';
@endphp

PÅMINDELSE: DIT BESØG {{ $timeframe }}
{{ strtoupper($branding['business_name'] ?? 'FIRMAFRISØR') }}

Hej {{ $customer->first_name ?? 'kunde' }},

@if($hoursUntil <= 2)
Dit frisørbesøg er om {{ $hoursUntil }} timer!
Vi ser frem til at se dig snart.
@else
Dette er en påmindelse om dit frisørbesøg i morgen.
Vi glæder os til at se dig!
@endif

---
DIT KOMMENDE BESØG
---

Booking nummer: {{ $booking->booking_number }}
Service: {{ $service->name ?? 'N/A' }}

Dato: {{ $booking->start_time->format('l, j. F Y') }}
Tid: {{ $booking->start_time->format('H:i') }} - {{ $booking->end_time->format('H:i') }}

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

@if(isset($directionsUrl) && $directionsUrl)
Få vejvisning: {{ $directionsUrl }}
@endif

@if($booking->canBeRescheduled())
Ændre tid: {{ $rescheduleUrl }}
@endif

@if($booking->canBeCancelled())
Afbestil: {{ $cancellationUrl }}
@endif

---
FØR DIT BESØG
---

@if($hoursUntil <= 2)
- KOM TIL TIDEN - dit besøg starter om {{ $hoursUntil }} timer
@else
- SÆT ALARM så du husker dit besøg i morgen
@endif
- Kom gerne 5-10 minutter før tid
- Medbring evt. inspiration billeder
@if($service->preparation_instructions)
- {{ $service->preparation_instructions }}
@endif
- Kontakt os hvis du bliver forsinket

@if(isset($branding['cancellation_policy']) && $branding['cancellation_policy'] && $booking->canBeCancelled())

AFBESTILLING:
{{ $branding['cancellation_policy'] }}
@endif

@if($location && ($location->phone || $location->email))

SPØRGSMÅL ELLER LØBENDE SENERE?
@if($location->phone)
Telefon: {{ $location->phone }}
@endif
@if($location->email)
Email: {{ $location->email }}
@endif
@endif

@if($hoursUntil <= 2)
Vi ser dig snart!
@else
Vi glæder os til at se dig i morgen!
@endif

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