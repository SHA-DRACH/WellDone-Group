<?php

return [
    /*
     * Minutes without activity before a signed-in person is signed out.
     * "Activity" is a page request, or typing / clicking on an open page,
     * which the browser reports at most every few minutes.
     */
    'idle_minutes' => (int) env('SESSION_IDLE_MINUTES', 30),

    /*
     * Staff (everyone except registered clients) must set up two-step sign-in
     * before they can use their dashboard. Clients may turn it on themselves.
     */
    'staff_two_factor' => (bool) env('STAFF_TWO_FACTOR', true),

    // Wrong codes allowed before the sign-in has to start again.
    'two_factor_attempts' => 5,
];
