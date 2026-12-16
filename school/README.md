# School gate: QR / RFID attendance with family SMS and email alerts

Requirements: PHP 8.1+ (pdo_mysql, curl, fileinfo, mbstring), MySQL 5.7+/MariaDB 10.3+, Apache (or Nginx with equivalent rules).

## Install
1. Upload the folder to your web server (for example `/var/www/html/school-gate`).
2. Import the database: `mysql -u root -p < schema.sql` (delete the two sample students afterwards).
3. Edit `config.php`: database login, school name, `device_key`, SMS provider and email mode.
4. Make `uploads/` and `storage/` writable by the web server user.
5. Create the first admin: `php create_admin.php admin "A-strong-password"`.
6. Open `/school-gate/login.php`, sign in, add students (with photo and family contacts), print ID cards.
7. Retry queue (cron, every minute): `* * * * * php /var/www/html/school-gate/cron_send.php`

## Going live
- Use HTTPS. Browsers only allow the camera on HTTPS or localhost.
- `sms.provider` and `email.mode` start as `log`: messages are written to `storage/messages.log` and nothing is really sent. Set `africastalking` or `twilio` for SMS, and `mail` for email (or put PHPMailer/SMTP into `send_email()` in `lib.php`).
- Ethiopian numbers like `0911223344` are saved as `+251911223344`.
- Messages that fail (no network, provider error) stay in the queue and are retried up to `max_attempts` times. See the Messages page.

## Gate hardware
- Camera: Gate page > Start camera. Turn off "Staff checks photo first" for fully automatic scans.
- USB QR scanner or USB RFID reader: they type the ID and press Enter into the Gate page box.
- ESP32 / Raspberry Pi reader (RC522, PN532): send the card ID to the API:
  `curl -X POST https://your-school.example/school-gate/api/scan.php -H "X-Device-Key: YOUR_KEY" -H "Content-Type: application/json" -d '{"code":"STU-1001","device":"main-gate"}'`
  The card must hold the same text as the student ID.

## Privacy
Student photos and phone numbers are personal data. Get parent consent, restrict access to staff, use HTTPS, back up the database, and remove old records according to your school policy.

## Android app (installable web app)
1. Open the site in Chrome on the Android phone or tablet (HTTPS required) and sign in.
2. Tap **Install app** in the menu bar (or Chrome menu > Install app). A School Gate icon appears on the home screen and opens full screen at the Gate page.
3. Gate tablet tips: sign in once, keep the charger connected, and turn on "Staff checks photo first" if a guard is present. The screen stays awake while the camera is on.
4. NFC: on Android Chrome the **Start NFC** button appears. Tap a card or tag on the back of the phone. The tag should contain a text record equal to the student ID (write it with an app such as NFC Tools). If the tag has no text record, its serial number is used, so you can also set a student's ID to the tag serial.
5. Real APK or Play Store file (optional): enter your HTTPS address at pwabuilder.com and choose Android to get an APK/AAB, or use Bubblewrap. No code changes are needed.
The app needs an internet connection: scans are recorded on the server, so nothing is saved while offline.
