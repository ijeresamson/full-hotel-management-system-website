# Grand Hotel & Resort: Hotel Management System

PHP 8.1+ (Core PHP, PDO), MySQL 8.0.16+, gold premium design.

## Setup
1. Create the database and all tables (one file, run once on a fresh server):
   `mysql -u root -p < database/hotel_db.sql`
   Optional demo rooms, prices and gallery:
   `mysql -u root -p hotel_db < database/demo_data.sql`
2. Set environment variables or edit `config/config.php`: DB_HOST, DB_NAME, DB_USER, DB_PASS.
3. Create the first administrator (the database has no default account): `php scripts/create_admin.php "Ada Okafor" ada@example.com "A-strong-password"`
4. Point the web server's document root at `public/`.
5. Optional: set PAYSTACK_SECRET_KEY to use real Paystack payments. Leave it empty for test mode.
6. Paystack webhook URL: https://your-domain/webhooks/paystack.php
7. Cron, every 5 minutes: `php /path/to/scripts/expire_holds.php`

## Staff areas
- Dashboard: arrivals, in-house guests, pending holds, monthly revenue
- Reservations: search, filter, confirm, check in, check out, no-show, cancel, record payments, full history
- Rooms: room status and housekeeping status, every change logged
- Guest messages from the contact form

## Guest areas
Home, About, Rooms and suites, room pages, Gallery (from the database), Contact, booking with live
availability and VAT, pay online (Paystack) or on arrival, confirmation, and find-my-booking.

## Important notes
- Test mode: with no Paystack key and APP_ENV=development, a "Simulate successful payment" button appears. Set APP_ENV=production on the live site so it is never shown.
- Rooms are locked during booking, so two guests cannot take the same room.
- Unpaid online bookings hold the room for `hold_minutes_unpaid_online` (30 minutes) and are released by the cron script.
- Refunds are made in the Paystack dashboard and must be recorded manually as refund payments.
- Images are illustrations. Replace files in public/assets/img/ with real photos (same names) for production.

## Forgot the admin password or it is locked
Run this from the project folder (sets a new password and unlocks the account):
`php scripts/set_password.php you@gmail.com "NewPassword123"`

Accounts lock for 15 minutes after 5 wrong passwords. Use the script above to reset it immediately.

## Photos and uploads
- Room photos are uploaded on each room type's page. Accepted types: JPG, PNG, WEBP (up to 5 MB each).
- Files are saved in `public/assets/uploads/rooms/`. The `.htaccess` in `public/assets/uploads/` stops PHP from running there.
- If uploads fail on XAMPP, raise these in `php.ini` and restart Apache:
  `upload_max_filesize = 8M` and `post_max_size = 40M`.

## Taxes and VAT
Admins manage taxes on the **Taxes & VAT** page. Active taxes apply to new bookings only. Past bookings keep the tax they were charged.
