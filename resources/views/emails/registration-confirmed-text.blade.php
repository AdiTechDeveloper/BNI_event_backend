Dear {{ $name }},

Your registration for {{ $eventName }} is confirmed.

Reg. No.: {{ $regNo }}
Date: {{ $dateText ? $dayName.', '.$dateText : 'To be announced' }}
Venue: {{ $venueName }}{{ $venueAddress ? ', '.$venueAddress : '' }}

Your entry QR code is in this email. You can also open your pass here:
{{ $passUrl }}

Please show this QR code at the registration desk when you arrive. Keep this email or save a screenshot on your phone.

Need help? Call or WhatsApp {{ $supportPhone }}

We look forward to welcoming you.

{{ $teamName }}