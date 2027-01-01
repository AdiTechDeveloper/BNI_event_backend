<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no">
<meta name="color-scheme" content="light only">
<meta name="supported-color-schemes" content="light only">
<title>Registration confirmed: {{ $eventName }}</title>
<!--[if mso]><style>table{border-collapse:collapse}td,p,a,span{font-family:Arial,sans-serif !important}</style><![endif]-->
<!--[if !mso]><!--><link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@112,900&amp;family=Inter:wght@400;600;700&amp;display=swap" rel="stylesheet"><!--<![endif]-->
<style>
body{margin:0;padding:0;width:100%;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
img{border:0;display:block;outline:none;text-decoration:none}
.d{font-stretch:112%}
@@media (max-width:599px){
  .w{width:100% !important}
  .p{padding-left:20px !important;padding-right:20px !important}
  .h{font-size:25px !important;line-height:29px !important}
  .ring{width:72px !important;height:72px !important}
  .s{display:block !important;width:100% !important;box-sizing:border-box !important}
  .s2{padding-top:18px !important}
  .g{display:none !important}
  .b{padding-top:12px !important}
}
</style>
</head>
<body style="margin:0;padding:0;background-color:#F2F0E6;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#F2F0E6;">Reg. No. {{ $regNo }}. Your entry QR code{{ $dateText ? ' for '.$dayName.', '.$dateText : '' }} is inside.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F2F0E6" style="background-color:#F2F0E6;">
<tr><td align="center">
<table role="presentation" class="w" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;">

<!-- Logo -->
<tr><td class="p" style="padding:32px 40px 28px 40px;">
<img src="{{ $assetUrl }}/trident-logo.png" width="230" alt="{{ $eventName }}" style="width:230px;height:auto;font-family:Arial,sans-serif;font-size:20px;font-weight:bold;color:#111111;">
</td></tr>

<!-- Headline -->
<tr><td class="p" bgcolor="#C8102E" style="background-color:#C8102E;padding:34px 40px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td valign="middle"><h1 class="h d" style="margin:0;font-family:Archivo,'Arial Black',Arial,sans-serif;font-weight:900;font-size:38px;line-height:41px;color:#FFFFFF;text-transform:uppercase;">Registration<br>confirmed.</h1></td>
<td valign="middle" align="right" width="112"><img class="ring" src="{{ $assetUrl }}/power-circle.png" width="112" height="112" alt="" style="width:112px;height:112px;"></td>
</tr></table>
</td></tr>

<!-- Message -->
<tr><td class="p" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:34px 40px 26px 40px;font-family:Inter,Arial,sans-serif;font-size:16px;line-height:25px;color:#111111;">
<p style="margin:0 0 12px 0;">Dear {{ $name }},</p>
<p style="margin:0;">Your registration for <strong>{{ $eventName }}</strong> is confirmed. This is your entry pass.</p>
</td></tr>

<!-- Entry pass -->
<tr><td class="p" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:0 40px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:2px solid #111111;">
<tr><td bgcolor="#111111" style="background-color:#111111;padding:14px 20px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td style="font-family:Inter,Arial,sans-serif;font-size:14px;line-height:22px;color:#F2F0E6;">Reg. No.</td>
<td class="d" align="right" style="font-family:Archivo,'Arial Black',Arial,sans-serif;font-weight:900;font-size:20px;line-height:22px;color:#FFFFFF;">{{ $regNo }}</td>
</tr></table>
</td></tr>
<tr><td align="center" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:28px 20px 10px 20px;">
<img src="{{ $message->embedData($qrPng, 'entry-qr.png', 'image/png') }}" width="220" height="220" alt="Your entry QR code. If you cannot see it, choose to show images in this email." style="width:220px;height:220px;background-color:#FFFFFF;font-family:Arial,sans-serif;font-size:14px;color:#111111;">
</td></tr>
<tr><td align="center" style="padding:0 20px 26px 20px;">
<p class="d" style="margin:0;font-family:Archivo,'Arial Black',Arial,sans-serif;font-weight:900;font-size:22px;line-height:28px;color:#111111;">{{ $name }}</p>
</td></tr>
<tr><td style="padding:0 20px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:2px dashed #111111;font-size:0;line-height:0;">&nbsp;</td></tr></table></td></tr>
<tr><td style="padding:20px 20px 24px 20px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td class="s" width="40%" valign="top" style="font-family:Inter,Arial,sans-serif;font-size:16px;line-height:23px;color:#111111;"><span style="font-size:14px;color:#5C5A57;">Date</span><br><strong>@if($dateText){{ $dayName }},<br>{{ $dateText }}@else To be announced @endif</strong></td>
<td class="s s2" width="60%" valign="top" style="font-family:Inter,Arial,sans-serif;font-size:16px;line-height:23px;color:#111111;"><span style="font-size:14px;color:#5C5A57;">Venue</span><br><strong>{{ $venueName }}</strong>@if($venueAddress)<br>{{ $venueAddress }}@endif</td>
</tr></table>
</td></tr>
</table>
</td></tr>

<!-- What to do -->
<tr><td class="p" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:26px 40px 24px 40px;font-family:Inter,Arial,sans-serif;font-size:16px;line-height:25px;color:#111111;">
<p style="margin:0;">Please show this QR code at the registration desk when you arrive. Keep this email or save a screenshot on your phone.</p>
</td></tr>

<!-- Buttons -->
<tr><td class="p" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:0 40px 36px 40px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
@if($calendarUrl)
<td class="s" width="254" valign="top"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="#C8102E" style="background-color:#C8102E;border:2px solid #C8102E;"><a href="{{ $calendarUrl }}" target="_blank" style="display:block;padding:13px 10px;font-family:Inter,Arial,sans-serif;font-size:16px;line-height:20px;font-weight:bold;color:#FFFFFF;text-decoration:none;">Add to Google Calendar</a></td></tr></table></td>
@endif
<td class="g" width="12" style="font-size:0;line-height:0;">&nbsp;</td>
<td class="s b" width="254" valign="top"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="border:2px solid #111111;"><a href="{{ $mapUrl }}" target="_blank" style="display:block;padding:13px 10px;font-family:Inter,Arial,sans-serif;font-size:16px;line-height:20px;font-weight:bold;color:#111111;text-decoration:none;">Find the venue</a></td></tr></table></td>
</tr></table>
</td></tr>

<!-- Sign-off -->
<tr><td class="p" style="padding:30px 40px 40px 40px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td class="s" valign="top" style="font-family:Inter,Arial,sans-serif;font-size:15px;line-height:23px;color:#111111;">
<p style="margin:0 0 14px 0;">Need help? <a href="tel:+{{ $supportDigits }}" style="color:#C8102E;font-weight:bold;text-decoration:underline;">Call</a> or <a href="https://wa.me/{{ $supportDigits }}" target="_blank" style="color:#C8102E;font-weight:bold;text-decoration:underline;">WhatsApp</a><br><a href="tel:+{{ $supportDigits }}" style="color:#C8102E;font-weight:bold;text-decoration:underline;white-space:nowrap;">{{ $supportPhone }}</a></p>
<p style="margin:0;">We look forward to welcoming you.<br><strong>{{ $teamName }}</strong></p>
</td>
<td class="s s2" valign="bottom" align="right" width="120"><img src="{{ $assetUrl }}/ltx4-logo.png" width="96" alt="LT X4 Fortune" style="width:96px;height:auto;font-family:Arial,sans-serif;font-size:14px;color:#111111;"></td>
</tr></table>
</td></tr>

</table>
</td></tr></table>
</body>
</html>