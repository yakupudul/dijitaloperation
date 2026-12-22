<?php

/*
 * Site ölçümü (yakup 2026-12-22): visits and contacts of the customers' own websites, sent by the connector (1.39.0).
 */
return [
    // Copies and samples whose visitors are us: the connector is updated there, the measurement starts switched off.
    'demo_hosts' => ['kralsoftware.com', 'acelewebsite.com'],

    // A click on a paid ad keeps its address and click id this long (Google looks back 60 days for invalid clicks).
    'ad_click_days' => (int) env('MOXDOP_SITE_AD_CLICK_DAYS', 60),
    // The pages of a visit, one by one; the visit itself (source, first page, contact) stays longer.
    'step_days' => (int) env('MOXDOP_SITE_STEP_DAYS', 190),
    'visit_months' => (int) env('MOXDOP_SITE_VISIT_MONTHS', 25),

    // The first message of a new chat is matched to the only WhatsApp press this many minutes before it.
    'message_minutes' => 15,
    'form_minutes' => 5,

    // Repeated ad clicks from one address: this many in one day, or this many in the period.
    'repeat_in_day' => 3,
    'repeat_in_period' => 5,
];
