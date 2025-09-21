TAK FOR DIT BESØG!
{{ strtoupper($branding['business_name'] ?? 'FIRMAFRISØR') }}

Kære {{ $customer->first_name ?? 'kunde' }},

Tak for dit besøg hos os! Vi håber du er tilfreds med din behandling og dit nye look.

---
DIT NYLIGE BESØG
---

Booking nummer: {{ $booking->booking_number }}
Service: {{ $service->name ?? 'N/A' }}
Dato: {{ $booking->start_time->format('l, j. F Y') }}

@if($staff)
Frisør: {{ $staff->first_name }} {{ $staff->last_name }}
@endif

@if($booking->service_completed_at)
Afsluttet: {{ $booking->service_completed_at->format('H:i') }}
@endif

---
HVORDAN VAR DIT BESØG?
---

Din feedback hjælper os med at blive endnu bedre. Det tager kun 2 minutter!

Giv feedback: {{ $feedbackUrl }}

Del din oplevelse og hjælp andre kunder.

@if($aftercareInstructions)

EFTERBEHANDLING:
{{ $aftercareInstructions }}
@else

GENERELLE RÅD EFTER BEHANDLING:
- Undgå at vaske håret de første 24 timer efter farvning
- Brug produkter der passer til din hårtype
- Book din næste tid i god tid
- Kontakt os hvis du har spørgsmål
@endif

---
BOOK DIN NÆSTE TID
---

@if($staff)
{{ $staff->first_name }} og resten af teamet ser frem til at se dig igen!
@else
Vi ser frem til at se dig igen snart!
@endif

Book næste besøg: {{ $rebookUrl }}

@if($staff)
Book direkte med {{ $staff->first_name }} eller vælg en anden frisør.
@else
Vælg den tid og frisør der passer dig bedst.
@endif

@if(isset($branding['loyalty_program_text']) && $branding['loyalty_program_text'])

LOYALITETSPROGRAM:
{{ $branding['loyalty_program_text'] }}
@endif

@if(isset($branding['special_offer_text']) && $branding['special_offer_text'])

SÆRLIGT TILBUD TIL DIG:
{{ $branding['special_offer_text'] }}
@endif

@if(isset($branding['social_media']) && !empty($branding['social_media']))

FØLG OS PÅ SOCIALE MEDIER:
Se inspiration, tips og eksempler på vores arbejde

@foreach($branding['social_media'] as $platform => $social)
{{ $social['name'] }}: {{ $social['url'] }}
@endforeach
@endif

@if($location && ($location->phone || $location->email))

HAR DU SPØRGSMÅL?
@if($location->phone)
Telefon: {{ $location->phone }}
@endif
@if($location->email)
Email: {{ $location->email }}
@endif
@endif

Tak fordi du valgte os!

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

@if(isset($unsubscribeUrl))

Klik her hvis du ikke ønsker at modtage follow-up emails: {{ $unsubscribeUrl }}
@endif