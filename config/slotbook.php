<?php

return [
    /*
     * Requests per minute per IP for public write endpoints (create / cancel booking).
     */
    'booking_rate_limit' => (int) env('SLOTBOOK_BOOKING_RATE_LIMIT', 10),

    /*
     * Requests per minute per IP for public read endpoints (business, availability).
     */
    'public_rate_limit' => (int) env('SLOTBOOK_PUBLIC_RATE_LIMIT', 120),

    /*
     * Reminder emails go out this many hours before the appointment.
     */
    'reminder_hours_before' => (int) env('SLOTBOOK_REMINDER_HOURS', 24),

    /*
     * Demo mode pre-fills the demo admin login on the "/" page. Turn off anywhere public.
     */
    'demo_mode' => (bool) env('SLOTBOOK_DEMO_MODE', false),
    'demo_business_slug' => env('SLOTBOOK_DEMO_BUSINESS', 'glow-studio'),
    'demo_admin_email' => 'admin@glow-studio.test',
    // Seed-only credential for the local demo admin. Override in .env.
    'demo_admin_password' => env('SLOTBOOK_DEMO_ADMIN_PASSWORD', 'password'),
];
