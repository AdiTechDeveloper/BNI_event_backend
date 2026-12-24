<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Your event login code</title>
</head>
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                       style="max-width:480px; background:#ffffff; border-radius:12px; padding:32px;">
                    <tr>
                        <td>
                            <p style="margin:0 0 16px; font-size:16px;">
                                Hello{{ $attendeeName ? ' ' . $attendeeName : '' }},
                            </p>
                            <p style="margin:0 0 24px; font-size:16px;">
                                Use this code to log in to your event dashboard:
                            </p>
                            <p style="margin:0 0 24px; font-size:36px; font-weight:bold; letter-spacing:8px; text-align:center;">
                                {{ $code }}
                            </p>
                            <p style="margin:0 0 8px; font-size:14px; color:#4b5563;">
                                This code is valid for {{ $validMinutes }} minutes and can be used only once.
                            </p>
                            <p style="margin:0; font-size:14px; color:#4b5563;">
                                If you did not ask for this code, you can ignore this email.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>