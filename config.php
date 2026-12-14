<?php
/* Barber King website settings. For most people nothing here needs to change.
   DB_TYPE 'sqlite' = no database setup, data is kept in the data/ folder (default).
   DB_TYPE 'mysql'  = fill in the four DB_ lines with the details from your hosting control panel. */
const DB_TYPE = 'sqlite';
const DB_HOST = 'localhost';
const DB_NAME = '';
const DB_USER = '';
const DB_PASS = '';

const TZ        = 'Asia/Colombo';
const SHOP_NAME = 'Barber King';
const SHOP_PHONE = '0771 38 30 38';
const SHOP_WA   = '94771383038';           // WhatsApp number, digits only with country code
const SHOP_ADDR = 'No. 3 Museum Road, Kathankudi';

const OPEN      = '10:00';
const CLOSE     = '19:00';
const BREAK_FROM = '15:00';
const BREAK_TO   = '15:45';
const CLOSED_WEEKDAYS = [5];               // 0 Sunday ... 5 Friday
const BOOK_DAYS = 7;                       // customers can book today plus the next 6 days
const LEAD_MINUTES = 60;                   // no booking for a time less than this from now
const STEP = 15;                           // minutes between start times
/* Closing time of one barber on one weekday (0 Sunday ... 6 Saturday), by first name */
const STAFF_END = ['Farhan' => [4 => '23:45'], 'Niranjan' => [4 => '20:30']];

/* Price by barber level. Same rule as the POS. */
const LEVELS = [
  'trainee'      => ['pct', 70],
  'junior'       => ['pct', 75],
  'senior'       => ['plus', 300],
  'super_senior' => ['plus', 400],
];
const LEVEL_NAMES = ['trainee' => 'Trainee', 'junior' => 'Junior', 'senior' => 'Senior barber', 'super_senior' => 'Super senior'];

/* Owner alerts and Google Calendar */
const OWNER_EMAIL = 'barberkinglanka@gmail.com';   // each new booking is emailed here with a calendar invite

/* Weddings (Baba King Weddings page: wedding.php) */
const WEDDING_BARBER      = 'Farhan';              // this barber is blocked on the wedding day
const WEDDING_BLOCK_HOURS = 4;                     // hours blocked in Kathankudi and within 60 km (whole day beyond 60 km)
const WEDDING_FEE = ['kathankudi' => 10000, 'near' => 15000, 'far' => 15000];   // per function
const WEDDING_TRAVEL = ['kathankudi' => 0, 'near' => 5000, 'far' => 10000];     // added for outside Kathankudi
const WEDDING_LOCS = ['kathankudi' => 'Inside Kathankudi', 'near' => 'Outside Kathankudi, within 60 km', 'far' => 'Beyond 60 km'];
