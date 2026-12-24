# WhatsApp templates (Mart2Meta)

The event app sends two WhatsApp messages through the Mart2Meta panel:

1. **Login code (OTP)**: sent when an attendee logs in with their mobile number.
2. **Registration thank-you**: sent right after someone registers.

Both are Meta template messages. Each template must be created and approved in the Mart2Meta panel before it can be sent.

---

## Template 1: Login code

| Setting | Value |
|---|---|
| Template name | `trident_login_code` |
| Category | **Authentication** |
| Language | English (`en`) |
| Code delivery / button | **Copy code** |
| Button text | `Copy code` |
| Add security recommendation | Yes (adds "For your security, do not share this code.") |
| Add expiry time | Yes, **10 minutes** |

### Body

Meta writes the body of authentication templates itself. It reads like this:

```
{{1}} is your verification code. For your security, do not share this code.

This code expires in 10 minutes.
```

### Sample value

| Variable | Sample |
|---|---|
| `{{1}}` | `123456` |

### How the app sends it

- API: `POST https://login.mart2meta.com/api/{UID}/contact/send-template-message`
- The 6 digit code goes in `field_1`.
- The code is valid for 10 minutes. A new code can be asked for after 60 seconds.

---

## Template 2: Registration thank-you

| Setting | Value |
|---|---|
| Template name | `trident_registration_thank_you` |
| Category | **Utility** |
| Language | English (`en`) |
| Header | Text: `Registration confirmed` (optional) |
| Footer | `TRIDENT Expo & Conclave 2.0 · BNI Poseidon` (optional) |
| Buttons | None |

No QR code or pass link is sent in this message. Attendees see their QR pass on the event website by logging in with their mobile number.

### Body

Copy this exactly, including the empty lines. It has only 3 variables and enough fixed text, so Meta accepts it
(too many variables for a short text gives the error "Parameters words ratio exceeds limit").

```
Hello {{1}},

Thank you for registering for TRIDENT Expo & Conclave 2.0, presented by BNI Poseidon and LT X4.

Your registration ID is {{2}}. Please keep this message safe and share your registration ID at the help desk if you need any assistance on the day of the event.

Date: Sunday, 7 February 2027
Venue: {{3}}

Your QR entry pass is available on the event website. Log in with this mobile number to see it at any time.

We look forward to welcoming you into the Power Circle.
```

### Variables (the app sends them in this order)

| Variable | Meaning | Sample value for approval |
|---|---|---|
| `{{1}}` | Attendee name | `Rahul Shah` |
| `{{2}}` | Registration ID | `TRI-0001` |
| `{{3}}` | Venue | `To be announced · Ahmedabad` |

The order is set in `.env` with `WHATSAPP_WELCOME_FIELDS=name,registration_no,venue`.
Other values that can be used: `event`, `date`, `pass_link`. If the template is changed, change this line to match.

The event name and date are fixed text in this template. If the date changes, edit the template in the panel (or create a new one and update `.env`).

### How the app sends it

- API: `POST https://login.mart2meta.com/api/{UID}/contact/send-template`
- Values go in `parameters` as one text: `{Rahul Shah},{TRI-0001},{To be announced · Ahmedabad}`
- A comma inside a value would split it wrongly, so the app replaces it with ` · `.
- `template_media_type` is `simple`. `dynamic_url_1` to `dynamic_url_3` are empty.

---

## Rules that help approval

- Keep the **Utility** category. Promotional words ("offer", "hurry", "limited seats", "book now") make Meta move it to **Marketing**, which costs more and can be blocked by users.
- Do not start or end the body with a variable. The body above starts with "Hello" and ends with a sentence, which is correct.
- Never put two variables next to each other without text between them.
- Keep plenty of fixed text around the variables. Meta rejects templates with too many variables for their length.
- If Meta rejects a template, read the reason in the panel, fix the text and submit again with a **new name** (for example `trident_registration_thank_you_v2`), then update `.env`.

---

## `.env` settings (backend, `D:\event-app\.env`)

```dotenv
WHATSAPP_DRIVER=mart2meta
WHATSAPP_M2M_UID=your_uid_from_the_api_page
WHATSAPP_M2M_TOKEN=your_api_access_token
WHATSAPP_M2M_PHONE_NUMBER_ID=your_phone_number_id
WHATSAPP_M2M_OTP_TEMPLATE=trident_login_code
WHATSAPP_M2M_WELCOME_TEMPLATE=trident_registration_thank_you
WHATSAPP_M2M_LANGUAGE=en
WHATSAPP_WELCOME_FIELDS=name,registration_no,venue
FRONTEND_URL=https://yourdomain.com
```

Notes:

- `WHATSAPP_M2M_TOKEN` is only the token, without the word `Bearer`, quotes or spaces.
- `WHATSAPP_M2M_LANGUAGE` must match the language the templates were approved in (`en` or `en_US`).
- `FRONTEND_URL` must be the live site address, so the pass link opens on the attendee's phone.
- Never share the token or commit `.env` to Git.
- After any change run `php artisan config:clear`.

For local testing without sending anything, use `WHATSAPP_DRIVER=log`. Messages are then written to `storage/logs/laravel.log`, and the login page shows the code in a toast.

---

## Testing

```powershell
php artisan config:clear

# Thank-you template with sample data
php artisan whatsapp:test 9876543210

# Login code template with the code 123456
php artisan whatsapp:test 9876543210 --otp
```

Then test the real flow:

1. Register on the event page with your own mobile number. The thank-you message should arrive.
2. Open "See my pass", enter the same mobile number and use the code from WhatsApp.

---

## Troubleshooting

Failed messages are written to `storage/logs/laravel.log` as `WhatsApp send failed`, with the panel's answer.

| Panel answer | Meaning | Fix |
|---|---|---|
| `Invalid Token` | API token or UID is wrong | Copy the API Access Token and UID again from the panel's API page |
| Template not found | Name or language does not match | Check the exact template name and language in the panel |
| Template not approved | Still pending or rejected | Wait for approval, or fix and resubmit |
| Parameter count mismatch | The template and `WHATSAPP_WELCOME_FIELDS` do not match | The number of names in `WHATSAPP_WELCOME_FIELDS` must equal the variables in the template (3 here) |
| Parameters words ratio exceeds limit (while creating) | Too many variables for the text length | Use the body above, or add more fixed text |
| No message, no error | Number is not on WhatsApp, or the daily limit was reached | Check the number; ask Mart2Meta about the account's messaging limit |

### Where the code lives

| File | What it does |
|---|---|
| `config/whatsapp.php` | All WhatsApp settings, read from `.env` |
| `app/Services/WhatsAppService.php` | Sends messages (log, http, meta, mart2meta drivers) |
| `app/Services/WelcomeMessageSender.php` | Builds the thank-you values after registration |
| `app/Http/Controllers/Api/Attendee/AttendeeAuthController.php` | Login code request and check |
| `app/Console/Commands/WhatsAppTest.php` | `php artisan whatsapp:test` |
