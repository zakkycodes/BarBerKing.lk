# Barber King website and booking system

Upload everything in this folder to your hosting (register.lk), into the folder of www.barberking.lk (or a subfolder such as /book).

## Go live in 5 minutes
1. In the hosting File Manager (or FTP) upload all files, keeping the folders (`assets`, `data`).
2. Open `https://barberking.lk/admin.php` (add your subfolder if you used one). It asks you to choose an admin password. The database is created automatically (it uses a file in the `data` folder, no setup needed).
3. Open `https://barberking.lk/` : this is the booking page customers use.

Needs PHP 7.4 or newer with SQLite (almost every host has it). If your host prefers MySQL, create a database in the control panel and fill the DB_ lines in `config.php`.

## What customers see
Choose services, barber (or any), day (today and next 6 days, Friday closed), a time, name and WhatsApp number. Bookings are confirmed automatically (switch off in admin if you prefer to approve each one). You can still reject or delete any booking. They get a reference and a button to send the booking to your WhatsApp.

Rules built in: one active booking per mobile number, only haircut and beard take the chair (facials, waxing and the rest are add-ons), no booking inside the 15:00 to 15:45 break, Thursday late hours, price by barber level (senior +300, super senior +400, junior 75%, trainee 70%), 3 no-shows blocks a number.

## Admin (admin.php)
Bookings (confirm, reject, completed, no-show, WhatsApp the customer), Services and prices, Staff and levels, Calendar (close a day, block a time, open a special day or a Friday), Connect POS.


## Weddings (wedding.php, "Baba King Weddings")
Customers give the wedding date and time, an optional reception, where (inside Kathankudi, within 60 km, beyond 60 km), place, and services. The estimate = function fee + travel + services. Rates are in `config.php` (WEDDING_FEE, WEDDING_TRAVEL): Rs 10,000 per function inside Kathankudi; outside Rs 15,000 plus travel Rs 5,000 (within 60 km) or Rs 10,000 (beyond). Change them if I read your rates wrong.
The date is held at once: Farhan is blocked for 4 hours from the start time (the whole day beyond 60 km), so shop bookings cannot take that time. Wedding requests stay pending until you Confirm in admin, Weddings. Reject or Delete releases the date. A Friday wedding is allowed.

## Google Calendar (barberkinglanka@gmail.com)
Admin, Google Calendar tab shows a private address. In Google Calendar choose Other calendars, +, From URL, paste it. All shop bookings and weddings appear (Google refreshes every few hours). Each new booking and wedding is also emailed to the owner address with a calendar invite attached, for an instant alert (check spam the first time). Change the address in config.php (OWNER_EMAIL).

## Not included yet
WhatsApp OTP at sign-up, customer accounts and loyalty points on the website, automatic WhatsApp or SMS messages, gallery and reviews. New bookings show in admin (page refreshes every minute) and in the POS dashboard; there is no automatic phone alert to you yet.

## Security
Change the admin password if shared. `config.php`, `lib.php` and `data/` are blocked from the web by `.htaccess` (works on Apache/cPanel hosts). If your host uses Nginx, ask them to block those files.


## About the POS
The POS is separate and is not part of this website.
