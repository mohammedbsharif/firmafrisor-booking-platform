<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use Carbon\Carbon;

class IcsGenerator
{
    const METHOD_REQUEST = 'REQUEST';
    const METHOD_CANCEL = 'CANCEL';
    const PRODID = '-//Firmafrisør//Booking System//DA';

    /**
     * Generate ICS calendar invite for booking
     */
    public function generateBookingInvite(Booking $booking, string $method = self::METHOD_REQUEST): string
    {
        $booking->load(['customer', 'service', 'location', 'assignedStaff']);

        $uid = $this->generateUID($booking);
        $sequence = $this->getSequenceNumber($booking);
        $timestamp = now()->utc()->format('Ymd\THis\Z');

        $ics = "BEGIN:VCALENDAR\r\n";
        $ics .= "VERSION:2.0\r\n";
        $ics .= "PRODID:" . self::PRODID . "\r\n";
        $ics .= "METHOD:" . $method . "\r\n";
        $ics .= "CALSCALE:GREGORIAN\r\n";

        // Add timezone definition for Europe/Copenhagen
        $ics .= $this->generateTimezoneComponent();

        $ics .= "BEGIN:VEVENT\r\n";
        $ics .= "UID:" . $uid . "\r\n";
        $ics .= "DTSTAMP:" . $timestamp . "\r\n";
        $ics .= "SEQUENCE:" . $sequence . "\r\n";

        if ($method === self::METHOD_CANCEL) {
            $ics .= "STATUS:CANCELLED\r\n";
        } else {
            $ics .= "STATUS:CONFIRMED\r\n";
        }

        // Event times in local timezone
        $startTime = $booking->start_time->setTimezone($booking->timezone ?? 'Europe/Copenhagen');
        $endTime = $booking->end_time->setTimezone($booking->timezone ?? 'Europe/Copenhagen');

        $ics .= "DTSTART;TZID=Europe/Copenhagen:" . $startTime->format('Ymd\THis') . "\r\n";
        $ics .= "DTEND;TZID=Europe/Copenhagen:" . $endTime->format('Ymd\THis') . "\r\n";

        // Event details
        $summary = $this->generateSummary($booking);
        $description = $this->generateDescription($booking);
        $location = $this->generateLocation($booking);

        $ics .= "SUMMARY:" . $this->escapeString($summary) . "\r\n";
        $ics .= "DESCRIPTION:" . $this->escapeString($description) . "\r\n";

        if ($location) {
            $ics .= "LOCATION:" . $this->escapeString($location) . "\r\n";
        }

        // Organizer (salon)
        $tenant = tenant();
        $organizerEmail = $booking->location->email ?? $tenant->email ?? 'noreply@firmafrisor.dk';
        $organizerName = $booking->location->name ?? $tenant->name ?? 'Firmafrisør';
        $ics .= "ORGANIZER;CN=" . $this->escapeString($organizerName) . ":mailto:" . $organizerEmail . "\r\n";

        // Attendee (customer)
        if ($booking->customer && $booking->customer->email) {
            $customerName = $booking->customer->first_name . ' ' . $booking->customer->last_name;
            $ics .= "ATTENDEE;CN=" . $this->escapeString($customerName) . ";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=TRUE:mailto:" . $booking->customer->email . "\r\n";
        }

        // Categories and classification
        $ics .= "CATEGORIES:APPOINTMENT,BEAUTY,SALON\r\n";
        $ics .= "CLASS:PUBLIC\r\n";

        // Reminder alarms
        if ($method !== self::METHOD_CANCEL) {
            $ics .= $this->generateAlarms();
        }

        // Custom properties for booking system integration
        $ics .= "X-BOOKING-NUMBER:" . $booking->booking_number . "\r\n";
        $ics .= "X-BOOKING-ID:" . $booking->id . "\r\n";
        $ics .= "X-TENANT-ID:" . tenant('id') . "\r\n";

        $ics .= "END:VEVENT\r\n";
        $ics .= "END:VCALENDAR\r\n";

        return $ics;
    }

    /**
     * Generate timezone component for Europe/Copenhagen
     */
    protected function generateTimezoneComponent(): string
    {
        $tz = "BEGIN:VTIMEZONE\r\n";
        $tz .= "TZID:Europe/Copenhagen\r\n";
        $tz .= "BEGIN:DAYLIGHT\r\n";
        $tz .= "DTSTART:20240331T030000\r\n";
        $tz .= "RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU\r\n";
        $tz .= "TZOFFSETFROM:+0100\r\n";
        $tz .= "TZOFFSETTO:+0200\r\n";
        $tz .= "TZNAME:CEST\r\n";
        $tz .= "END:DAYLIGHT\r\n";
        $tz .= "BEGIN:STANDARD\r\n";
        $tz .= "DTSTART:20241027T020000\r\n";
        $tz .= "RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU\r\n";
        $tz .= "TZOFFSETFROM:+0200\r\n";
        $tz .= "TZOFFSETTO:+0100\r\n";
        $tz .= "TZNAME:CET\r\n";
        $tz .= "END:STANDARD\r\n";
        $tz .= "END:VTIMEZONE\r\n";

        return $tz;
    }

    /**
     * Generate unique UID for the booking
     */
    protected function generateUID(Booking $booking): string
    {
        return 'booking-' . $booking->id . '-' . $booking->booking_number . '@' . (tenant('domain') ?? 'firmafrisor.dk');
    }

    /**
     * Get sequence number for the booking (for updates)
     */
    protected function getSequenceNumber(Booking $booking): int
    {
        return $booking->reschedule_count ?? 0;
    }

    /**
     * Generate event summary
     */
    protected function generateSummary(Booking $booking): string
    {
        $serviceName = $booking->service->name ?? 'Frisørbesøg';
        $locationName = $booking->location->name ?? '';

        if ($locationName) {
            return $serviceName . ' - ' . $locationName;
        }

        return $serviceName;
    }

    /**
     * Generate event description
     */
    protected function generateDescription(Booking $booking): string
    {
        $lines = [];

        $lines[] = "Booking: " . $booking->booking_number;

        if ($booking->service) {
            $lines[] = "Service: " . $booking->service->name;
            if ($booking->service->description) {
                $lines[] = "Beskrivelse: " . $booking->service->description;
            }
            $lines[] = "Varighed: " . ($booking->duration_minutes ?? $booking->service->duration_minutes) . " minutter";
        }

        if ($booking->assignedStaff) {
            $lines[] = "Frisør: " . $booking->assignedStaff->first_name . ' ' . $booking->assignedStaff->last_name;
        }

        if ($booking->customer_notes) {
            $lines[] = "Kundens noter: " . $booking->customer_notes;
        }

        if ($booking->total_amount > 0) {
            $lines[] = "Pris: " . number_format($booking->total_amount, 0) . " DKK";
        }

        // Add cancellation policy
        $cancellationHours = $booking->service->cancellation_hours ?? 24;
        $lines[] = "";
        $lines[] = "Afbestilling: Minimum " . $cancellationHours . " timer før tid.";

        // Add contact information
        $tenant = tenant();
        if ($booking->location && $booking->location->phone) {
            $lines[] = "Telefon: " . $booking->location->phone;
        } elseif ($tenant && $tenant->phone) {
            $lines[] = "Telefon: " . $tenant->phone;
        }

        return implode("\\n", $lines);
    }

    /**
     * Generate location string
     */
    protected function generateLocation(Booking $booking): ?string
    {
        if (!$booking->location) {
            return null;
        }

        $location = $booking->location;
        $parts = [];

        if ($location->name) {
            $parts[] = $location->name;
        }

        if ($location->address) {
            $parts[] = $location->address;
        }

        if ($location->city) {
            $addressPart = $location->postal_code ? $location->postal_code . ' ' . $location->city : $location->city;
            $parts[] = $addressPart;
        }

        return implode(', ', $parts);
    }

    /**
     * Generate alarm reminders
     */
    protected function generateAlarms(): string
    {
        $alarms = "";

        // 48-hour reminder
        $alarms .= "BEGIN:VALARM\r\n";
        $alarms .= "TRIGGER:-P2D\r\n";
        $alarms .= "ACTION:DISPLAY\r\n";
        $alarms .= "DESCRIPTION:Frisørbesøg i morgen - Husk at afbestille hvis nødvendigt\r\n";
        $alarms .= "END:VALARM\r\n";

        // 2-hour reminder
        $alarms .= "BEGIN:VALARM\r\n";
        $alarms .= "TRIGGER:-PT2H\r\n";
        $alarms .= "ACTION:DISPLAY\r\n";
        $alarms .= "DESCRIPTION:Frisørbesøg om 2 timer\r\n";
        $alarms .= "END:VALARM\r\n";

        return $alarms;
    }

    /**
     * Escape special characters for ICS format
     */
    protected function escapeString(string $str): string
    {
        // Escape special characters according to RFC 5545
        $str = str_replace(['\\', ';', ',', "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $str);

        // Remove any remaining line breaks and normalize whitespace
        $str = preg_replace('/\s+/', ' ', $str);

        // Fold long lines (75 characters max)
        return $this->foldLine($str);
    }

    /**
     * Fold long lines according to RFC 5545
     */
    protected function foldLine(string $line, int $maxLength = 75): string
    {
        if (strlen($line) <= $maxLength) {
            return $line;
        }

        $folded = '';
        $offset = 0;

        while ($offset < strlen($line)) {
            if ($offset === 0) {
                $lineLength = $maxLength;
            } else {
                $lineLength = $maxLength - 1; // Account for space in continuation
            }

            $chunk = substr($line, $offset, $lineLength);

            if ($offset > 0) {
                $folded .= "\r\n " . $chunk;
            } else {
                $folded .= $chunk;
            }

            $offset += $lineLength;
        }

        return $folded;
    }

    /**
     * Generate cancellation ICS
     */
    public function generateCancellationInvite(Booking $booking): string
    {
        return $this->generateBookingInvite($booking, self::METHOD_CANCEL);
    }

    /**
     * Generate reminder ICS (for periodic reminders)
     */
    public function generateReminderInvite(Booking $booking): string
    {
        $booking->load(['customer', 'service', 'location', 'assignedStaff']);

        $uid = $this->generateUID($booking) . '-reminder-' . time();
        $timestamp = now()->utc()->format('Ymd\THis\Z');

        $ics = "BEGIN:VCALENDAR\r\n";
        $ics .= "VERSION:2.0\r\n";
        $ics .= "PRODID:" . self::PRODID . "\r\n";
        $ics .= "METHOD:PUBLISH\r\n";
        $ics .= "CALSCALE:GREGORIAN\r\n";

        $ics .= "BEGIN:VEVENT\r\n";
        $ics .= "UID:" . $uid . "\r\n";
        $ics .= "DTSTAMP:" . $timestamp . "\r\n";
        $ics .= "STATUS:CONFIRMED\r\n";

        // Reminder event is just a moment in time
        $reminderTime = now()->utc()->format('Ymd\THis\Z');
        $ics .= "DTSTART:" . $reminderTime . "\r\n";
        $ics .= "DTEND:" . $reminderTime . "\r\n";

        $summary = "Påmindelse: " . $this->generateSummary($booking);
        $description = "Dette er en påmindelse om dit kommende frisørbesøg:\\n\\n" . $this->generateDescription($booking);

        $ics .= "SUMMARY:" . $this->escapeString($summary) . "\r\n";
        $ics .= "DESCRIPTION:" . $this->escapeString($description) . "\r\n";

        $ics .= "CATEGORIES:REMINDER\r\n";
        $ics .= "CLASS:PUBLIC\r\n";

        $ics .= "X-BOOKING-NUMBER:" . $booking->booking_number . "\r\n";
        $ics .= "X-BOOKING-ID:" . $booking->id . "\r\n";

        $ics .= "END:VEVENT\r\n";
        $ics .= "END:VCALENDAR\r\n";

        return $ics;
    }
}